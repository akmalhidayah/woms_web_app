<?php

namespace App\Http\Controllers\Admin\Hpp;

use App\Domain\Orders\Enums\OrderDocumentType;
use App\Domain\Orders\Enums\OrderUserNoteStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Hpp\ReplaceDiropsSignedDocumentRequest;
use App\Http\Requests\Admin\Hpp\StoreHppRequest;
use App\Http\Requests\Admin\Hpp\UploadDiropsSignedDocumentRequest;
use App\Models\ApprovalSignatureRollback;
use App\Models\Hpp;
use App\Models\HppSignature;
use App\Models\Order;
use App\Models\OrderDocument;
use App\Models\OrderScopeOfWork;
use App\Models\OutlineAgreement;
use App\Models\UnitWork;
use App\Models\User;
use App\Services\Approvals\ApprovalNotificationService;
use App\Services\Approvals\ApprovalPreviewFiles;
use App\Services\Approvals\ApprovalSignatureRollbackService;
use App\Services\Approvals\BulkApprovalNotificationService;
use App\Services\Orders\OrderDocumentService;
use App\Services\Pdf\GeneratedPdfCache;
use App\Support\HppApprovalFlow;
use App\Support\HppApprovalSignatureBuilder;
use App\Support\HppDocumentNumberGenerator;
use App\Support\HppIndexTabs;
use App\Support\HppSignatureIdentityResolver;
use App\Support\HppSpecialAreaPolicy;
use App\Support\PrivateDocumentStorage;
use App\Support\ScopeOfWorkPdfPresenter;
use App\Support\SignatureImageStorage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class HppController extends Controller
{
    public function __construct(
        private readonly HppApprovalSignatureBuilder $signatureBuilder,
        private readonly ApprovalNotificationService $approvalNotificationService,
        private readonly ApprovalSignatureRollbackService $rollbackService,
        private readonly HppDocumentNumberGenerator $documentNumberGenerator,
        private readonly BulkApprovalNotificationService $bulkNotificationService,
        private readonly HppSignatureIdentityResolver $identityResolver,
        private readonly HppSpecialAreaPolicy $specialAreaPolicy,
    ) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->string('search'));
        $activeTab = HppIndexTabs::fromRequest(
            $request->query('tab'),
            $request->query('status'),
        );

        $rowsQuery = Hpp::query()
            ->with([
                'order:id,seksi,unit_kerja,notifikasi',
                'order.documents:id,order_id,jenis_dokumen',
                'order.scopeOfWork:id,order_id',
                'creator:id,name,role',
                'outlineAgreement:id,nomor_oa',
                'unitWork:id,name',
                'signatures.signer:id,name,nomor_hp',
                'activeSignature.signer:id,name,nomor_hp',
                'budgetVerification',
                'purchaseOrder',
                'lhppBasts',
            ])
            ->search($search);

        $rows = HppIndexTabs::apply($rowsQuery, $activeTab)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $pendingHppOrders = Order::query()
            ->whereIn('catatan_status', [
                OrderUserNoteStatus::ApprovedJasa->value,
                OrderUserNoteStatus::ApprovedWorkshopJasa->value,
            ])
            ->whereHas('scopeOfWork')
            ->doesntHave('hpps')
            ->orderByDesc('tanggal_order')
            ->orderByDesc('id')
            ->get(['id', 'nomor_order', 'nama_pekerjaan', 'unit_kerja', 'seksi'])
            ->map(fn (Order $order): array => [
                'nomor_order' => (string) $order->nomor_order,
                'nama_pekerjaan' => (string) ($order->nama_pekerjaan ?? ''),
                'unit_kerja' => (string) ($order->unit_kerja ?? ''),
                'seksi' => (string) ($order->seksi ?? ''),
            ])
            ->values();

        $approvalReassignmentUsers = in_array($activeTab, [HppIndexTabs::APPROVED, HppIndexTabs::HISTORY], true)
            ? collect()
            : User::query()
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role', 'nomor_hp']);

        return view('admin.hpp.index', [
            'rows' => $rows,
            'search' => $search,
            'statusOptions' => Hpp::statusOptions(),
            'activeTab' => $activeTab,
            'tabOptions' => HppIndexTabs::options(),
            'tabCounts' => HppIndexTabs::counts(),
            'pendingHppOrders' => $pendingHppOrders,
            'approvalReassignmentUsers' => $approvalReassignmentUsers,
        ]);
    }

    public function create(): View
    {
        return view('admin.hpp.create');
    }

    public function edit(Hpp $hpp): View
    {
        Gate::authorize('update', $hpp);

        return view('admin.hpp.edit', [
            'hpp' => $hpp,
        ]);
    }

    public function pdf(Hpp $hpp, bool $approvalPreview = false): Response
    {
        $hpp->loadMissing([
            'order',
            'outlineAgreement.unitWork.department',
            'creator',
            'signatures.signer:id,name,inisial',
        ]);

        $finalDocumentSignature = $hpp->finalSignedDocumentSignature();

        if ($finalDocumentSignature?->hasUploadedSignedDocument()) {
            $path = $finalDocumentSignature->signed_document_path;
            $absolutePath = PrivateDocumentStorage::path($path);

            abort_unless($absolutePath !== null, Response::HTTP_NOT_FOUND);

            if ($approvalPreview) {
                return app(ApprovalPreviewFiles::class)->fileResponse(
                    request(),
                    $absolutePath,
                    $finalDocumentSignature->signed_document_original_name ?: basename($path),
                    $finalDocumentSignature->signed_document_mime_type
                        ?: (PrivateDocumentStorage::mimeType($path) ?: 'application/octet-stream'),
                );
            }

            return response()->file(
                $absolutePath,
                $this->pdfNoCacheHeaders([
                    'Content-Type' => $finalDocumentSignature->signed_document_mime_type
                        ?: (PrivateDocumentStorage::mimeType($path) ?: 'application/octet-stream'),
                    'Content-Disposition' => 'inline; filename="'.$this->safeFilename(
                        $finalDocumentSignature->signed_document_original_name
                            ?: basename($path)
                    ).'"',
                ]),
            );
        }

        $pdfCache = app(GeneratedPdfCache::class);
        $revision = $pdfCache->hppRevision($hpp);
        $filename = 'hpp-'.$hpp->nomor_order.'.pdf';

        if ($approvalPreview) {
            return app(ApprovalPreviewFiles::class)->lazyViewResponse(
                request(),
                $revision,
                'admin.hpp.hpppdf',
                fn (): array => ['hpp' => $hpp],
                $filename,
                'landscape',
            );
        }

        return $pdfCache->inlineResponse(
            request(),
            'hpp-single',
            $revision,
            $filename,
            fn (): string => Pdf::loadView('admin.hpp.hpppdf', [
                'hpp' => $hpp,
            ])->setPaper('a4', 'landscape')->output(),
            isFinal: $hpp->status === Hpp::STATUS_APPROVED,
            headers: $this->pdfNoCacheHeaders([
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$this->safeFilename($filename).'"',
            ]),
        );
    }

    public function supportingDocument(
        Hpp $hpp,
        OrderDocument $document,
        OrderDocumentService $documentService,
    ): BinaryFileResponse {
        abort_unless((int) $document->order_id === (int) $hpp->order_id, Response::HTTP_NOT_FOUND);
        abort_unless(in_array($document->jenis_dokumen, [
            OrderDocumentType::Abnormalitas,
            OrderDocumentType::GambarTeknik,
        ], true), Response::HTTP_NOT_FOUND);

        return $documentService->preview($document);
    }

    public function scopeOfWorkDocument(
        Hpp $hpp,
        OrderScopeOfWork $scopeOfWork,
        ScopeOfWorkPdfPresenter $presenter,
    ): Response {
        abort_unless((int) $scopeOfWork->order_id === (int) $hpp->order_id, Response::HTTP_NOT_FOUND);

        $scopeOfWork->loadMissing('creator');
        $order = $hpp->order()->firstOrFail();
        $order->loadMissing([
            'creator',
            'initialWork.outlineAgreement.unitWork',
            'latestHpp.outlineAgreement.unitWork',
        ]);
        $signaturePath = SignatureImageStorage::imageSource($scopeOfWork->tanda_tangan);
        $creatorName = $presenter->creatorName($scopeOfWork);
        $creatorUnitLabel = $presenter->creatorUnitLabel($order);
        $pdfCache = app(GeneratedPdfCache::class);

        return $pdfCache->inlineResponse(
            request(),
            'scope-of-work',
            $pdfCache->scopeOfWorkRevision($order, $scopeOfWork, $signaturePath, $creatorName, $creatorUnitLabel),
            'scope-of-work-'.$order->nomor_order.'.pdf',
            fn (): string => Pdf::loadView('admin.orders.scope-of-work-pdf', [
                'order' => $order,
                'scopeOfWork' => $scopeOfWork,
                'scopeItems' => $scopeOfWork->scope_items ?? [],
                'signaturePath' => $signaturePath,
                'creatorName' => $creatorName,
                'creatorUnitLabel' => $creatorUnitLabel,
            ])->setPaper('a4', 'portrait')->output(),
        );
    }

    public function diropsSignedDocument(Hpp $hpp): Response
    {
        $signature = $this->resolveDiropsSignature($hpp);
        abort_unless($signature?->hasUploadedSignedDocument(), Response::HTTP_NOT_FOUND);
        $absolutePath = PrivateDocumentStorage::path($signature->signed_document_path);
        abort_unless($absolutePath !== null, Response::HTTP_NOT_FOUND);

        return response()->file(
            $absolutePath,
            $this->pdfNoCacheHeaders([
                'Content-Type' => $signature->signed_document_mime_type ?: (PrivateDocumentStorage::mimeType($signature->signed_document_path) ?: 'application/octet-stream'),
                'Content-Disposition' => 'inline; filename="'.$this->safeFilename(
                    $signature->signed_document_original_name ?: basename($signature->signed_document_path)
                ).'"',
            ]),
        );
    }

    public function uploadDiropsSignedDocument(UploadDiropsSignedDocumentRequest $request, Hpp $hpp): RedirectResponse
    {
        $signature = $this->resolvePendingDiropsSignature($hpp);

        if (! $signature) {
            throw ValidationException::withMessages([
                'signed_document' => 'Upload dokumen hanya tersedia saat tahap DIROPS sedang aktif.',
            ]);
        }

        $file = $request->file('signed_document');
        $storedPath = PrivateDocumentStorage::storeUploadedFile(
            $file,
            'hpp/dirops-signed/'.$hpp->nomor_order,
            'dirops-signed-'.now()->format('YmdHis').'-'.Str::uuid().'.'.$file->getClientOriginalExtension(),
        );

        try {
            $processed = DB::transaction(function () use ($request, $signature, $file, $storedPath): bool {
                $lockedSignature = HppSignature::query()
                    ->whereKey($signature->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedSignature->isSigned()) {
                    return false;
                }

                abort_unless(
                    $lockedSignature->isPending() && $lockedSignature->role_key === 'dirops',
                    Response::HTTP_CONFLICT,
                    'Tahap DIROPS HPP tidak lagi aktif.'
                );

                $lockedSignature->update([
                    'status' => HppSignature::STATUS_SIGNED,
                    ...$this->identityResolver->snapshotAttributes($lockedSignature),
                    'opened_at' => $lockedSignature->opened_at ?: now(),
                    'signed_at' => now(),
                    'signed_document_path' => $storedPath,
                    'signed_document_original_name' => $file->getClientOriginalName(),
                    'signed_document_mime_type' => $file->getClientMimeType(),
                    'signed_document_uploaded_at' => now(),
                    'signed_ip' => $request->ip(),
                    'signed_user_agent' => substr((string) $request->userAgent(), 0, 2000),
                ]);

                $this->signatureBuilder->activateNextSignature($lockedSignature);

                return true;
            });
        } catch (\Throwable $exception) {
            PrivateDocumentStorage::delete($storedPath);

            throw $exception;
        }

        if (! $processed) {
            PrivateDocumentStorage::delete($storedPath);

            return redirect()
                ->route('admin.hpp.index')
                ->with('status', sprintf(
                    'Dokumen tanda tangan DIROPS untuk order %s sudah pernah diunggah.',
                    $hpp->nomor_order,
                ));
        }

        return redirect()
            ->route('admin.hpp.index')
            ->with('status', sprintf(
                'Dokumen tanda tangan DIROPS untuk order %s berhasil diunggah dan approval selesai.',
                $hpp->nomor_order,
            ));
    }

    public function replaceDiropsSignedDocument(ReplaceDiropsSignedDocumentRequest $request, Hpp $hpp): RedirectResponse
    {
        Gate::authorize('replaceDiropsSignedDocument', $hpp);

        $file = $request->file('signed_document');
        $directory = 'hpp/dirops-signed/'.$hpp->nomor_order;
        $filename = 'dirops-signed-'.now()->format('YmdHis').'-'.Str::uuid().'.pdf';
        $storedPath = $directory.'/'.$filename;

        try {
            $oldPath = DB::transaction(function () use ($hpp, $file, $directory, $filename, $storedPath): string {
                $lockedHpp = Hpp::query()
                    ->whereKey($hpp->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                $lockedSignature = HppSignature::query()
                    ->where('hpp_id', $lockedHpp->getKey())
                    ->where('role_key', 'dirops')
                    ->orderBy('step_order')
                    ->lockForUpdate()
                    ->first();

                if ($lockedHpp->status !== Hpp::STATUS_APPROVED
                    || ! $lockedSignature?->isSigned()
                    || ! $lockedSignature->hasUploadedSignedDocument()) {
                    throw ValidationException::withMessages([
                        'signed_document' => 'Penggantian hanya tersedia untuk HPP approved dengan dokumen final DIROPS yang sudah signed.',
                    ])->errorBag('replaceDiropsDocument');
                }

                $oldPath = $lockedSignature->signed_document_path;

                if (PrivateDocumentStorage::storeUploadedFile($file, $directory, $filename) !== $storedPath
                    || ! PrivateDocumentStorage::exists($storedPath)) {
                    throw new \RuntimeException('Dokumen final DIROPS pengganti gagal disimpan.');
                }

                if (! $lockedSignature->update([
                    'signed_document_path' => $storedPath,
                    'signed_document_original_name' => $file->getClientOriginalName(),
                    'signed_document_mime_type' => $file->getMimeType(),
                    'signed_document_uploaded_at' => now(),
                ])) {
                    throw new \RuntimeException('Metadata dokumen final DIROPS pengganti gagal disimpan.');
                }

                return $oldPath;
            });
        } catch (\Throwable $exception) {
            $this->deleteDiropsSignedDocumentFile($storedPath, $hpp->getKey());

            throw $exception;
        }

        $cleanupSucceeded = true;

        // Hapus file lama setelah commit, di luar penanganan kegagalan penyimpanan file baru.
        DB::afterCommit(function () use ($oldPath, $hpp, &$cleanupSucceeded): void {
            $cleanupSucceeded = $this->deleteDiropsSignedDocumentFile($oldPath, $hpp->getKey());
        });

        if (! $cleanupSucceeded) {
            return redirect()
                ->route('admin.hpp.index')
                ->with('warning', sprintf(
                    'Dokumen final DIROPS untuk order %s berhasil diganti, tetapi file lama gagal dihapus dari storage. Pembersihan file lama perlu ditindaklanjuti.',
                    $hpp->nomor_order,
                ));
        }

        return redirect()
            ->route('admin.hpp.index')
            ->with('status', sprintf(
                'Dokumen final DIROPS untuk order %s berhasil diganti.',
                $hpp->nomor_order,
            ));
    }

    public function regenerateActiveApprovalToken(Hpp $hpp): RedirectResponse
    {
        $signature = $this->resolveCurrentPendingSignature($hpp);

        if (! $signature) {
            throw ValidationException::withMessages([
                'approval' => 'Tidak ada step approval aktif yang bisa diperbarui tokennya.',
            ]);
        }

        if (! $signature->tokenExpired() && $signature->approvalUrl()) {
            throw ValidationException::withMessages([
                'approval' => 'Token approval aktif belum kedaluwarsa.',
            ]);
        }

        $this->signatureBuilder->issueToken($signature);

        return redirect()
            ->route('admin.hpp.index')
            ->with('status', sprintf(
                'Token approval untuk order %s berhasil diperbarui. Silakan salin link approval yang baru.',
                $hpp->nomor_order,
            ));
    }

    public function resendActiveApproval(Hpp $hpp): RedirectResponse
    {
        $signature = $this->resolveCurrentPendingSignature($hpp);

        abort_unless(
            $signature && ! $signature->tokenExpired() && $signature->approvalUrl(),
            Response::HTTP_CONFLICT,
            'Tidak ada link approval HPP aktif yang dapat dikirim ulang.'
        );

        if (! $this->approvalNotificationService->sendHpp($signature, true)) {
            abort(Response::HTTP_BAD_GATEWAY, 'Email approval HPP gagal dikirim.');
        }

        return back()->with('status', sprintf(
            'Link approval HPP berhasil dikirim ulang ke %s.',
            $signature->signer?->email ?: 'email approver',
        ));
    }

    public function resendAllActiveApprovals(): RedirectResponse
    {
        $result = $this->bulkNotificationService->resendActiveHppApprovals();

        return back()->with('status', $this->bulkNotificationService->resultMessage('HPP', $result));
    }

    public function regenerateAllExpiredApprovalTokens(): RedirectResponse
    {
        $result = $this->bulkNotificationService->regenerateExpiredHppApprovals();

        return back()->with('status', $this->bulkNotificationService->regenerationResultMessage('HPP', $result));
    }

    public function rollbackSignature(Request $request, Hpp $hpp, HppSignature $signature): RedirectResponse
    {
        $validated = $request->validate([
            'rollback_reason' => ['required', 'string', 'min:5', 'max:2000'],
            'send_email' => ['nullable', 'boolean'],
        ]);

        $rolledBackSignature = $this->rollbackService->rollbackHpp(
            $hpp,
            $signature,
            $request->user(),
            $validated['rollback_reason'],
            $request->boolean('send_email'),
        );

        return back()->with('status', sprintf(
            'Rollback TTD HPP step %s berhasil. Step aktif kembali ke %s.',
            $rolledBackSignature->step_order,
            $rolledBackSignature->displayRoleLabel(),
        ));
    }

    public function store(StoreHppRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $hpp = DB::transaction(function () use ($request, $validated): Hpp {
            $hpp = new Hpp;

            $this->fillHppFromRequest($hpp, $validated, $validated, true);
            $hpp->created_by = $request->user()?->id;

            if ($hpp->status === Hpp::STATUS_IN_REVIEW) {
                $this->documentNumberGenerator->assignTo($hpp, $hpp->submitted_at);
            }

            $hpp->save();

            if ($hpp->status === Hpp::STATUS_IN_REVIEW) {
                $this->signatureBuilder->ensureSignatures($hpp);
            }

            return $hpp;
        });

        return redirect()
            ->route('admin.hpp.index')
            ->with('status', sprintf(
                'HPP untuk order %s berhasil disimpan sebagai %s.',
                $hpp->nomor_order,
                $hpp->status === Hpp::STATUS_DRAFT ? 'draft' : 'pengajuan',
            ));
    }

    public function update(StoreHppRequest $request, Hpp $hpp): RedirectResponse
    {
        Gate::authorize('update', $hpp);

        $validated = $request->validated();

        [$lockedHpp, $needsApprovalReset] = DB::transaction(function () use ($request, $hpp, $validated): array {
            $lockedHpp = Hpp::query()
                ->whereKey($hpp->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedHpp->isEditable()) {
                throw ValidationException::withMessages([
                    'hpp' => $lockedHpp->hasDownstreamProcess()
                        ? 'HPP tidak dapat diubah karena sudah masuk tahap Verifikasi Anggaran, Purchase Order, atau BAST/LHPP.'
                        : 'HPP dengan status ini tidak dapat diubah.',
                ]);
            }

            $needsApprovalReset = $lockedHpp->hasApprovalProcess();

            if ($needsApprovalReset && ! $request->boolean('confirm_restart_approval')) {
                throw ValidationException::withMessages([
                    'confirm_restart_approval' => 'Konfirmasi mulai ulang approval wajib disetujui sebelum menyimpan perubahan HPP ini.',
                ]);
            }

            if ($needsApprovalReset) {
                $existingSignatures = $lockedHpp->signatures()
                    ->with('signer:id,name')
                    ->orderBy('step_order')
                    ->lockForUpdate()
                    ->get();

                if ($existingSignatures->isNotEmpty()) {
                    $this->recordRevisionApprovalRollbackAudit(
                        $lockedHpp,
                        $existingSignatures,
                        $request->user(),
                        trim((string) ($validated['revision_reason'] ?? '')),
                    );
                    $this->scheduleSignatureFilesDeletionAfterCommit($existingSignatures);
                }

                $lockedHpp->signatures()->delete();
                $lockedHpp->unsetRelation('signatures');
            }

            $this->fillHppFromRequest($lockedHpp, $validated, $validated, canReorderApprovalFlow: true);

            $lockedHpp->save();

            if ($lockedHpp->status === Hpp::STATUS_IN_REVIEW) {
                if (blank($lockedHpp->document_no)) {
                    $this->documentNumberGenerator->assignTo($lockedHpp, $lockedHpp->submitted_at);
                    $lockedHpp->save();
                }

                $this->signatureBuilder->ensureSignatures($lockedHpp);
            }

            return [$lockedHpp, $needsApprovalReset];
        });

        $statusMessage = match (true) {
            $needsApprovalReset && $lockedHpp->status === Hpp::STATUS_IN_REVIEW => sprintf(
                'HPP untuk order %s berhasil diperbarui. Tanda tangan lama dibatalkan dan approval dimulai ulang dari Step 1.',
                $lockedHpp->nomor_order,
            ),
            $needsApprovalReset && $lockedHpp->status === Hpp::STATUS_DRAFT => sprintf(
                'HPP untuk order %s berhasil ditarik kembali ke Draft dan seluruh tanda tangan sebelumnya dibatalkan.',
                $lockedHpp->nomor_order,
            ),
            default => sprintf(
                'HPP untuk order %s berhasil diperbarui sebagai %s.',
                $lockedHpp->nomor_order,
                $lockedHpp->status === Hpp::STATUS_DRAFT ? 'draft' : 'pengajuan',
            ),
        };

        return redirect()
            ->route('admin.hpp.index')
            ->with('status', $statusMessage);
    }

    public function destroy(Hpp $hpp): RedirectResponse
    {
        Gate::authorize('delete', $hpp);

        $nomorOrder = $hpp->nomor_order;
        $hpp->delete();

        return redirect()
            ->route('admin.hpp.index')
            ->with('status', sprintf(
                'HPP untuk order %s berhasil dihapus.',
                $nomorOrder,
            ));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private function buildItemGroups(array $payload): array
    {
        $groupLabels = $payload['jenis_label_visible'] ?? [];
        $subJenisItems = $payload['sub_jenis_item'] ?? [];
        $kategoriItems = $payload['kategori_item'] ?? [];
        $namaItems = $payload['nama_item'] ?? [];
        $jumlahItems = $payload['jumlah_item'] ?? [];
        $qtyItems = $payload['qty'] ?? [];
        $satuanItems = $payload['satuan'] ?? [];
        $hargaSatuanItems = $payload['harga_satuan'] ?? [];
        $keteranganItems = $payload['keterangan'] ?? [];

        $result = [];

        foreach ($groupLabels as $groupIndex => $groupLabel) {
            $items = [];
            $subtotal = '0.00';

            foreach (($namaItems[$groupIndex] ?? []) as $itemIndex => $namaItem) {
                $subJenisItem = trim((string) ($subJenisItems[$groupIndex][$itemIndex] ?? ''));
                $kategoriItem = trim((string) ($kategoriItems[$groupIndex][$itemIndex] ?? ''));
                $jumlahItem = (string) ($jumlahItems[$groupIndex][$itemIndex] ?? '');
                $qty = $this->normalizeNumericString($qtyItems[$groupIndex][$itemIndex] ?? '');
                $satuan = (string) ($satuanItems[$groupIndex][$itemIndex] ?? '');
                $hargaSatuan = $this->normalizeNumericString($hargaSatuanItems[$groupIndex][$itemIndex] ?? '');

                if (str_starts_with($qty, '-') || str_starts_with($hargaSatuan, '-')) {
                    throw ValidationException::withMessages([
                        'items' => 'Qty dan harga satuan item HPP tidak boleh bernilai negatif.',
                    ]);
                }

                $keterangan = (string) ($keteranganItems[$groupIndex][$itemIndex] ?? '');
                $hargaTotal = $this->normalizeCurrencyDecimal($this->multiplyCurrencyDecimal($qty, $hargaSatuan));

                if (
                    $subJenisItem === ''
                    && $kategoriItem === ''
                    && trim((string) $namaItem) === ''
                    && trim($jumlahItem) === ''
                    && $this->isZeroNumericString($qty)
                    && trim($satuan) === ''
                    && $this->isZeroNumericString($hargaSatuan)
                    && trim($keterangan) === ''
                ) {
                    continue;
                }

                $items[] = [
                    'sub_jenis_item' => $subJenisItem !== '' ? $subJenisItem : null,
                    'kategori_item' => $kategoriItem !== '' ? $kategoriItem : null,
                    'nama_item' => trim((string) $namaItem),
                    'jumlah_item' => trim($jumlahItem),
                    'qty' => $qty,
                    'satuan' => trim($satuan),
                    'harga_satuan' => $hargaSatuan,
                    'harga_total' => $hargaTotal,
                    'keterangan' => trim($keterangan),
                ];

                $subtotal = $this->addCurrencyDecimals($subtotal, $hargaTotal);
            }

            if ($items === []) {
                continue;
            }

            $result[] = [
                'jenis_item' => trim((string) $groupLabel) !== '' ? trim((string) $groupLabel) : 'Material/Jasa',
                'subtotal' => $subtotal,
                'items' => $items,
            ];
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>  $payload
     */
    private function fillHppFromRequest(
        Hpp $hpp,
        array $validated,
        array $payload,
        bool $canReorderApprovalFlow = true,
    ): void {
        $order = Order::query()->findOrFail($validated['order_id']);
        $outlineAgreement = OutlineAgreement::query()
            ->with(['unitWork:id,department_id,name', 'unitWork.department:id,name'])
            ->findOrFail($validated['outline_agreement_id']);
        $itemGroups = $this->buildItemGroups($payload);
        $totalKeseluruhan = $this->sumItemGroupSubtotals($itemGroups);
        $nilaiHppBucket = HppApprovalFlow::resolveBucketFromTotal($totalKeseluruhan);

        if ($validated['action'] === 'submit' && $this->isZeroOrNegativeCurrency($totalKeseluruhan)) {
            throw ValidationException::withMessages([
                'items' => 'Minimal satu item dengan nilai total lebih dari 0 wajib diisi saat submit HPP.',
            ]);
        }

        $areaPekerjaanKey = HppApprovalFlow::normalizeAreaKey($validated['area_pekerjaan']);
        $currentAreaKey = HppApprovalFlow::normalizeAreaKey((string) $hpp->area_pekerjaan);

        if (
            ! $canReorderApprovalFlow
            && (HppApprovalFlow::isSpecialArea($currentAreaKey) || HppApprovalFlow::isSpecialArea($areaPekerjaanKey))
            && (
                $currentAreaKey !== $areaPekerjaanKey
                || (string) $hpp->kategori_pekerjaan !== (string) $validated['kategori_pekerjaan']
                || (string) $hpp->nilai_hpp_bucket !== $nilaiHppBucket
            )
        ) {
            throw ValidationException::withMessages([
                'area_pekerjaan' => 'Kategori, Area Khusus, dan bucket nilai tidak dapat diubah setelah HPP masuk proses approval.',
            ]);
        }

        $approvalCase = HppApprovalFlow::resolvePreviewCase(
            $validated['kategori_pekerjaan'],
            $areaPekerjaanKey,
            $nilaiHppBucket,
        );

        $isSpecialArea = HppApprovalFlow::isSpecialArea($areaPekerjaanKey);
        $defaultApprovalFlow = $isSpecialArea && $canReorderApprovalFlow
            ? $this->specialAreaPolicy->resolveApprovalFlow(
                $order,
                $validated['kategori_pekerjaan'],
                $nilaiHppBucket,
                $validated['action'] === 'submit',
            )
            : HppApprovalFlow::resolveApprovalFlow(
                $validated['kategori_pekerjaan'],
                $areaPekerjaanKey,
                $nilaiHppBucket,
            );
        $approvalFlow = $canReorderApprovalFlow
            ? $this->resolveApprovalFlowSnapshot(
                $defaultApprovalFlow,
                $payload['approval_flow'] ?? [],
                $isSpecialArea,
            )
            : $this->existingApprovalFlowOrDefault($hpp, $defaultApprovalFlow);

        $hpp->fill([
            'order_id' => $order->id,
            'outline_agreement_id' => $outlineAgreement->id,
            'nomor_order' => $order->nomor_order,
            'nama_pekerjaan' => $order->nama_pekerjaan,
            'unit_kerja' => $order->unit_kerja,
            'departemen_peminta' => $this->resolveDepartmentForUnitName($order->unit_kerja),
            'unit_work_id' => $outlineAgreement->unit_work_id,
            'cost_centre' => ($validated['cost_centre'] ?? null) ?: null,
            'creator_note' => $validated['creator_note'] ?? null,
            'kategori_pekerjaan' => $validated['kategori_pekerjaan'],
            'area_pekerjaan' => HppApprovalFlow::displayArea($areaPekerjaanKey),
            'nilai_hpp_bucket' => $nilaiHppBucket,
            'unit_kerja_pengendali' => $outlineAgreement->unitWork?->name,
            'seksi_pengendali' => trim((string) $outlineAgreement->jenis_kontrak) !== ''
                ? trim((string) $outlineAgreement->jenis_kontrak)
                : null,
            'departemen_pengendali' => $outlineAgreement->unitWork?->department?->name,
            'outline_agreement' => $outlineAgreement->nomor_oa,
            'periode_outline_agreement' => $this->formatOutlineAgreementPeriod($outlineAgreement),
            'approval_case' => $approvalCase,
            'approval_flow' => $approvalFlow,
            'item_groups' => $itemGroups,
            'total_keseluruhan' => $totalKeseluruhan,
            'status' => $validated['action'] === 'submit' ? Hpp::STATUS_IN_REVIEW : Hpp::STATUS_DRAFT,
            'submitted_at' => $validated['action'] === 'submit' ? now() : null,
        ]);
    }

    /**
     * @param  list<string>  $defaultFlow
     * @return list<string>
     */
    private function existingApprovalFlowOrDefault(Hpp $hpp, array $defaultFlow): array
    {
        $existingFlow = is_array($hpp->approval_flow)
            ? collect($hpp->approval_flow)
                ->map(fn (mixed $role): string => trim((string) $role))
                ->filter()
                ->values()
                ->all()
            : [];

        return $existingFlow !== [] ? $existingFlow : array_values($defaultFlow);
    }

    /**
     * @param  list<string>  $defaultFlow
     * @return list<string>
     */
    private function resolveApprovalFlowSnapshot(
        array $defaultFlow,
        mixed $submittedFlow,
        bool $isSpecialArea = false,
    ): array {
        $submittedFlow = is_array($submittedFlow)
            ? collect($submittedFlow)
                ->map(fn (mixed $role): string => trim((string) $role))
                ->filter()
                ->values()
                ->all()
            : [];

        if ($defaultFlow === []) {
            throw ValidationException::withMessages([
                'approval_flow' => 'Default approval flow tidak ditemukan untuk kombinasi kategori, area, dan nilai HPP yang dipilih.',
            ]);
        }

        if ($submittedFlow === []) {
            return array_values($defaultFlow);
        }

        if (! $this->hasSameApprovalRoles($defaultFlow, $submittedFlow)) {
            throw ValidationException::withMessages([
                'approval_flow' => 'Snapshot approval flow hanya boleh diubah urutannya. Role approval tidak boleh ditambah, dihapus, atau diganti.',
            ]);
        }

        if (in_array('DIROPS', $submittedFlow, true) && end($submittedFlow) !== 'DIROPS') {
            throw ValidationException::withMessages([
                'approval_flow' => 'DIROPS harus tetap menjadi step terakhir karena tahap ini memakai upload dokumen final.',
            ]);
        }

        if ($isSpecialArea && $submittedFlow !== array_values($defaultFlow)) {
            throw ValidationException::withMessages([
                'approval_flow' => 'Urutan approval HPP Khusus harus mengikuti urutan Counter Part, Peminta, Pengendali, lalu DIROPS sesuai matriks Dalam.',
            ]);
        }

        return array_values($submittedFlow);
    }

    /**
     * @param  list<string>  $left
     * @param  list<string>  $right
     */
    private function hasSameApprovalRoles(array $left, array $right): bool
    {
        $normalize = static function (array $roles): array {
            return array_values(array_filter(
                array_map(
                    static fn (mixed $role): string => trim((string) $role),
                    $roles
                ),
                static fn (string $role): bool => $role !== ''
            ));
        };

        $left = $normalize($left);
        $right = $normalize($right);

        if (count($left) !== count($right)) {
            return false;
        }

        $leftCounts = array_count_values($left);
        $rightCounts = array_count_values($right);

        ksort($leftCounts);
        ksort($rightCounts);

        return $leftCounts === $rightCounts;
    }

    private function deleteDiropsSignedDocumentFile(string $path, int $hppId): bool
    {
        $failureType = 'delete_returned_false';

        try {
            if (str_starts_with($path, '/') || str_contains($path, '..')
                || str_contains($path, '://') || str_starts_with($path, 'data:')) {
                throw new \RuntimeException('Path dokumen final DIROPS tidak valid untuk dihapus.');
            }

            if (PrivateDocumentStorage::delete($path)) {
                return true;
            }
        } catch (\Throwable $exception) {
            $failureType = $exception::class;
        }

        Log::error('Failed to clean up HPP DIROPS signed document.', [
            'hpp_id' => $hppId,
            'failure_type' => $failureType,
        ]);

        return false;
    }

    private function resolvePendingDiropsSignature(Hpp $hpp): ?HppSignature
    {
        $hpp->loadMissing('signatures');

        return $hpp->signatures->first(function (HppSignature $signature): bool {
            return $signature->role_key === 'dirops' && $signature->isPending();
        });
    }

    private function resolveCurrentPendingSignature(Hpp $hpp): ?HppSignature
    {
        $hpp->loadMissing('signatures');

        return $hpp->signatures->first(function (HppSignature $signature): bool {
            return $signature->isPending();
        });
    }

    private function resolveDiropsSignature(Hpp $hpp): ?HppSignature
    {
        $hpp->loadMissing('signatures');

        return $hpp->signatures->first(function (HppSignature $signature): bool {
            return $signature->role_key === 'dirops';
        });
    }

    private function safeFilename(?string $filename): string
    {
        $filename = trim((string) $filename);

        return $filename !== '' ? str_replace('"', '', $filename) : 'document';
    }

    /**
     * @param  array<string, string>  $headers
     * @return array<string, string>
     */
    private function pdfNoCacheHeaders(array $headers = []): array
    {
        return array_merge($headers, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $itemGroups
     */
    private function sumItemGroupSubtotals(array $itemGroups): string
    {
        $total = '0.00';

        foreach ($itemGroups as $group) {
            $total = $this->addCurrencyDecimals(
                $total,
                $this->normalizeCurrencyDecimal($group['subtotal'] ?? '0'),
            );
        }

        return $total;
    }

    private function normalizeNumericString(mixed $value): string
    {
        $raw = trim((string) $value);

        if ($raw === '') {
            return '0';
        }

        $cleaned = preg_replace('/[^0-9,.\-]/', '', $raw) ?? '';

        if ($cleaned === '' || $cleaned === '-' || $cleaned === '.' || $cleaned === ',') {
            return '0';
        }

        $isNegative = str_starts_with($cleaned, '-');
        $unsigned = str_replace('-', '', $cleaned);

        if ($unsigned === '' || $unsigned === '.' || $unsigned === ',') {
            return '0';
        }

        if (str_contains($unsigned, ',') && str_contains($unsigned, '.')) {
            $unsigned = strrpos($unsigned, ',') > strrpos($unsigned, '.')
                ? str_replace(',', '.', str_replace('.', '', $unsigned))
                : str_replace(',', '', $unsigned);
        } elseif (str_contains($unsigned, ',')) {
            $unsigned = substr_count($unsigned, ',') > 1
                ? str_replace(',', '', $unsigned)
                : str_replace(',', '.', $unsigned);
        } elseif (substr_count($unsigned, '.') > 1) {
            $unsigned = str_replace('.', '', $unsigned);
        }

        if (! preg_match('/^\d*(?:\.\d*)?$/', $unsigned)) {
            return '0';
        }

        [$integer, $decimal] = array_pad(explode('.', $unsigned, 2), 2, '');
        $integer = ltrim($integer, '0');
        $integer = $integer === '' ? '0' : $integer;
        $decimal = rtrim(substr($decimal, 0, 6), '0');

        if ($integer === '0' && $decimal === '') {
            return '0';
        }

        return ($isNegative ? '-' : '').$integer.($decimal !== '' ? ".{$decimal}" : '');
    }

    private function normalizeCurrencyDecimal(mixed $value): string
    {
        return $this->fromMinorUnits($this->toMinorUnits($value));
    }

    private function isZeroNumericString(string $value): bool
    {
        return $this->normalizeNumericString($value) === '0';
    }

    private function isZeroOrNegativeCurrency(string $value): bool
    {
        return $this->toMinorUnits($value) <= 0;
    }

    private function multiplyCurrencyDecimal(string $left, string $right): string
    {
        $normalizedQty = $this->normalizeNumericString($left);
        $moneyMinor = $this->toMinorUnits($right);

        if ($normalizedQty === '0' || $moneyMinor === 0) {
            return '0.00';
        }

        $qtyNegative = str_starts_with($normalizedQty, '-');
        $unsignedQty = ltrim($normalizedQty, '-');
        [$wholeStr, $fractionStr] = array_pad(explode('.', $unsignedQty, 2), 2, '');
        $fractionStr = substr($fractionStr, 0, 6);
        $scale = $fractionStr !== '' ? (10 ** strlen($fractionStr)) : 1;

        $sign = ($qtyNegative !== ($moneyMinor < 0)) ? -1 : 1;
        $absMoneyMinor = abs($moneyMinor);
        $wholeTotal = ((int) ($wholeStr === '' ? '0' : $wholeStr)) * $absMoneyMinor;
        $fractionTotal = $fractionStr !== ''
            ? intdiv((((int) $fractionStr) * $absMoneyMinor) + intdiv($scale, 2), $scale)
            : 0;

        return $this->fromMinorUnits($sign * ($wholeTotal + $fractionTotal));
    }

    private function addCurrencyDecimals(string $left, string $right): string
    {
        return $this->fromMinorUnits($this->toMinorUnits($left) + $this->toMinorUnits($right));
    }

    private function toMinorUnits(mixed $value): int
    {
        $normalized = $this->normalizeNumericString($value);
        $negative = str_starts_with($normalized, '-');
        $unsigned = ltrim($normalized, '-');
        [$whole, $fraction] = array_pad(explode('.', $unsigned, 2), 2, '');
        $padded = str_pad($fraction, 3, '0');
        $cents = ((int) ($whole === '' ? '0' : $whole) * 100)
            + (int) substr($padded, 0, 2)
            + (((int) $padded[2]) >= 5 ? 1 : 0);

        return $negative ? -$cents : $cents;
    }

    private function fromMinorUnits(int $minor): string
    {
        $negative = $minor < 0 ? '-' : '';
        $abs = abs($minor);

        return sprintf('%s%d.%02d', $negative, intdiv($abs, 100), $abs % 100);
    }

    private function formatOutlineAgreementPeriod(OutlineAgreement $outlineAgreement): ?string
    {
        $start = $outlineAgreement->current_period_start?->format('d/m/Y');
        $end = $outlineAgreement->current_period_end?->format('d/m/Y');

        if (! $start && ! $end) {
            return null;
        }

        return trim(sprintf('%s - %s', $start ?: '-', $end ?: '-'));
    }

    private function resolveDepartmentForUnitName(?string $unitName): ?string
    {
        $unitName = trim((string) $unitName);

        if ($unitName === '') {
            return null;
        }

        return UnitWork::query()
            ->with('department:id,name')
            ->where('name', $unitName)
            ->first()
            ?->department
            ?->name;
    }

    /**
     * @param  Collection<int, HppSignature>  $existingSignatures
     */
    private function recordRevisionApprovalRollbackAudit(
        Hpp $hpp,
        Collection $existingSignatures,
        ?User $actor,
        string $reason,
    ): void {
        /** @var HppSignature $anchorSignature */
        $anchorSignature = $existingSignatures->first(
            fn (HppSignature $signature): bool => $signature->isSigned()
        ) ?? $existingSignatures->firstOrFail();

        $signerName = filled($anchorSignature->signer_name_snapshot)
            ? $anchorSignature->signer_name_snapshot
            : ($anchorSignature->signer?->name ?? '');

        ApprovalSignatureRollback::query()->create([
            'document_type' => 'hpp',
            'document_id' => $hpp->id,
            'signature_type' => HppSignature::class,
            'signature_id' => $anchorSignature->getKey(),
            'step_order' => $anchorSignature->step_order,
            'role_key' => $anchorSignature->role_key,
            'role_label' => $anchorSignature->role_label,
            'signer_user_id' => $anchorSignature->signer_user_id,
            'signer_name' => $signerName,
            'rollback_by' => $actor?->id,
            'rollback_reason' => $reason !== ''
                ? $reason
                : 'Revisi HPP oleh admin (approval dimulai ulang dari Step 1)',
            'rolled_back_at' => now(),
            'affected_signature_ids' => $existingSignatures->pluck('id')->values()->all(),
            'previous_payload' => $existingSignatures
                ->map(fn (HppSignature $signature): array => $this->snapshotSignatureForAudit($signature))
                ->values()
                ->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotSignatureForAudit(HppSignature $signature): array
    {
        return [
            'id' => $signature->getKey(),
            'step_order' => $signature->step_order,
            'role_key' => $signature->role_key,
            'role_label' => $signature->role_label,
            'signer_user_id' => $signature->signer_user_id,
            'signer_name_snapshot' => $signature->signer_name_snapshot,
            'signer_position_snapshot' => $signature->signer_position_snapshot,
            'signer_department_snapshot' => $signature->signer_department_snapshot,
            'signer_unit_snapshot' => $signature->signer_unit_snapshot,
            'signer_section_snapshot' => $signature->signer_section_snapshot,
            'status' => $signature->status,
            'token_hash' => $signature->token_hash,
            'token_expires_at' => optional($signature->token_expires_at)?->toJSON(),
            'opened_at' => optional($signature->opened_at)?->toJSON(),
            'signed_at' => optional($signature->signed_at)?->toJSON(),
            'has_signature_data' => filled($signature->signature_data),
            'signed_document_path' => $signature->signed_document_path,
            'signed_document_original_name' => $signature->signed_document_original_name,
            'signed_document_mime_type' => $signature->signed_document_mime_type,
            'signed_document_uploaded_at' => optional($signature->signed_document_uploaded_at)?->toJSON(),
            'approval_note' => $signature->approval_note,
            'signed_ip' => $signature->signed_ip,
            'signed_user_agent' => $signature->signed_user_agent,
        ];
    }

    /**
     * @param  Collection<int, HppSignature>  $existingSignatures
     */
    private function scheduleSignatureFilesDeletionAfterCommit(Collection $existingSignatures): void
    {
        $paths = $existingSignatures
            ->flatMap(fn (HppSignature $signature): array => [
                $signature->signature_data,
                $signature->signed_document_path,
            ])
            ->filter(fn (mixed $path): bool => is_string($path)
                && trim($path) !== ''
                && ! str_starts_with($path, 'data:')
                && ! str_starts_with($path, '/')
                && ! str_contains($path, '://')
                && ! str_contains($path, '..'))
            ->unique()
            ->values()
            ->all();

        if ($paths === []) {
            return;
        }

        DB::afterCommit(function () use ($paths): void {
            foreach ($paths as $path) {
                try {
                    PrivateDocumentStorage::delete($path);
                } catch (\Throwable $exception) {
                    Log::warning('HPP revision approval file cleanup failed.', [
                        'path' => $path,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }
        });
    }
}
