<?php

namespace App\Http\Controllers\Pkm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pkm\Lhpp\UploadBastDiropsSignedDocumentRequest;
use App\Http\Requests\Pkm\StoreLhppBastRequest;
use App\Models\FabricationConstructionContract;
use App\Models\Garansi;
use App\Models\Hpp;
use App\Models\LhppBast;
use App\Models\LhppBastImage;
use App\Models\LhppBastSignature;
use App\Models\Order;
use App\Models\VendorWorkType;
use App\Models\VendorWorkTypeSection;
use App\Services\Approvals\ApprovalNotificationService;
use App\Services\Approvals\BulkApprovalNotificationService;
use App\Services\Approvals\PkmBulkResendCooldownService;
use App\Services\Pkm\BastDeletionService;
use App\Services\Pkm\BastItemSnapshotService;
use App\Services\Pkm\BastPdfAttachmentService;
use App\Support\ApprovalFlowSignerPreview;
use App\Support\BastApprovalFlow;
use App\Support\BastApprovalSignatureBuilder;
use App\Support\BastDisplayLabel;
use App\Support\BastDocumentNumberGenerator;
use App\Support\BastEffectiveApprovalFlowResolver;
use App\Support\BastIndexTabs;
use App\Support\PdfMergeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class LhppController extends Controller
{
    public function __construct(
        private readonly BastApprovalSignatureBuilder $signatureBuilder,
        private readonly ApprovalNotificationService $approvalNotificationService,
        private readonly BastDocumentNumberGenerator $documentNumberGenerator,
        private readonly BastDeletionService $bastDeletionService,
        private readonly BastEffectiveApprovalFlowResolver $effectiveFlowResolver,
        private readonly BastIndexTabs $indexTabs,
        private readonly BastItemSnapshotService $bastItemSnapshotService,
        private readonly BastPdfAttachmentService $bastPdfAttachmentService,
        private readonly BulkApprovalNotificationService $bulkNotificationService,
        private readonly PkmBulkResendCooldownService $bulkResendCooldownService,
    ) {}

    public function index(Request $request): View
    {
        try {
            $search = trim((string) $request->string('search'));
            $activeTab = $this->indexTabs->normalize($request->string('tab')->toString());

            $baseQuery = LhppBast::query()
                ->with([
                    'terminTwo.signatures.signer:id,name,nomor_hp',
                    'terminTwo.activeSignature.signer:id,name,nomor_hp',
                    'garansi',
                    'signatures.signer:id,name,nomor_hp',
                    'activeSignature.signer:id,name,nomor_hp',
                    'order:id,nomor_order,notifikasi',
                ])
                ->where('termin_type', 'termin_1')
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($builder) use ($search): void {
                        $builder
                            ->where('nomor_order', 'like', "%{$search}%")
                            ->orWhere('notifikasi', 'like', "%{$search}%")
                            ->orWhere('purchase_order_number', 'like', "%{$search}%")
                            ->orWhere('unit_kerja', 'like', "%{$search}%")
                            ->orWhere('seksi', 'like', "%{$search}%")
                            ->orWhere('deskripsi_pekerjaan', 'like', "%{$search}%")
                            ->orWhereHas('order', function ($orderQuery) use ($search): void {
                                $orderQuery->where('notifikasi', 'like', "%{$search}%");
                            });
                    });
                });

            $this->indexTabs->apply($baseQuery, $activeTab, BastIndexTabs::CONTEXT_PKM);
            $this->indexTabs->applyLatestActivityOrder($baseQuery);

            $lhpps = $baseQuery
                ->paginate(8)
                ->withQueryString();

            $pendingTerminOneOrders = $this->eligibleOrders()
                ->map(fn (Order $order): array => [
                    'nomor_order' => (string) $order->nomor_order,
                    'notifikasi' => (string) ($order->notifikasi ?? ''),
                    'deskripsi_pekerjaan' => (string) ($order->nama_pekerjaan ?? ''),
                    'purchase_order_number' => (string) ($order->purchaseOrder?->purchase_order_number ?? ''),
                    'tipe_pekerjaan' => '',
                    'unit_kerja' => (string) ($order->unit_kerja ?? ''),
                    'seksi' => (string) ($order->seksi ?? ''),
                ])
                ->values();

            return view('dashboards.pkm', [
                'pageTitle' => 'BAST / LHPP',
                'pageDescription' => 'Monitoring laporan hasil pekerjaan dan dokumen BAST/LHPP PKM.',
                'lhpps' => $lhpps,
                'search' => $search,
                'activeTab' => $activeTab,
                'tabOptions' => $this->indexTabs->options(BastIndexTabs::CONTEXT_PKM),
                'tabCounts' => $this->indexTabs->counts(BastIndexTabs::CONTEXT_PKM),
                'pendingTerminOneOrders' => $pendingTerminOneOrders,
                'activeTokens' => collect(),
                'bulkResendAvailableAt' => $this->bulkResendCooldownService
                    ->availableAt(PkmBulkResendCooldownService::DOCUMENT_BAST),
            ]);
        } catch (Throwable $exception) {
            $this->rethrowExpectedException($exception);
            Log::error('Failed to load PKM LHPP index page.', [
                'status_code' => Response::HTTP_INTERNAL_SERVER_ERROR,
                'user_id' => $request->user()?->id,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Terjadi kesalahan saat memuat daftar LHPP PKM.');
        }
    }

    public function create(Request $request): View
    {
        try {
            return $this->buildFormView($request, null, [
                'pageTitle' => 'Form LHPP',
                'pageDescription' => 'Form pembuatan BAST/LHPP PKM.',
                'formTitle' => 'Buat BAST / LHPP',
                'formAction' => route('pkm.lhpp.store'),
                'formMethod' => 'POST',
                'submitLabel' => 'Simpan',
            ], 'termin_1');
        } catch (Throwable $exception) {
            $this->rethrowExpectedException($exception);
            Log::error('Failed to load PKM LHPP create form.', [
                'status_code' => Response::HTTP_INTERNAL_SERVER_ERROR,
                'user_id' => $request->user()?->id,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Terjadi kesalahan saat memuat form LHPP PKM.');
        }
    }

    public function createTerminTwo(Request $request, string $nomorOrder): View|RedirectResponse
    {
        try {
            $terminOne = $this->resolveLhppByOrderAndTermin($nomorOrder, 'termin_1');

            abort_if(! $terminOne, Response::HTTP_NOT_FOUND, 'BAST Termin 1 tidak ditemukan.');
            abort_if(($terminOne->termin1_status ?? 'belum') !== 'sudah', Response::HTTP_BAD_REQUEST, 'BAST Termin 2 hanya bisa dibuat setelah Termin 1 sudah dibayar.');
            abort_if((int) ($terminOne->garansi?->garansi_months ?? -1) === 0, Response::HTTP_BAD_REQUEST, 'BAST Termin 2 tidak diperlukan untuk order tanpa garansi.');

            if ($terminOne->terminTwo) {
                return redirect()->route('pkm.lhpp.edit', [
                    'nomorOrder' => $terminOne->nomor_order,
                    'termin' => 'termin-2',
                ]);
            }

            return $this->buildFormView($request, null, [
                'pageTitle' => 'Form LHPP',
                'pageDescription' => 'Form pembuatan BAST termin 2 PKM.',
                'formTitle' => 'Buat BAST Termin 2',
                'formAction' => route('pkm.lhpp.store'),
                'formMethod' => 'POST',
                'submitLabel' => 'Simpan',
            ], 'termin_2', $terminOne);
        } catch (Throwable $exception) {
            if ($exception instanceof HttpExceptionInterface) {
                throw $exception;
            }

            Log::error('Failed to load PKM LHPP termin 2 create form.', [
                'status_code' => Response::HTTP_INTERNAL_SERVER_ERROR,
                'user_id' => $request->user()?->id,
                'nomor_order' => $nomorOrder,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Terjadi kesalahan saat memuat form BAST Termin 2 PKM.');
        }
    }

    public function edit(Request $request, string $nomorOrder, string $termin): View
    {
        $terminType = $this->normalizeTerminType($termin);

        try {
            $lhpp = $this->resolveLhppByOrderAndTermin($nomorOrder, $terminType);

            abort_if(! $lhpp, Response::HTTP_NOT_FOUND, 'Data BAST tidak ditemukan.');

            $lhpp->loadMissing(['garansi', 'parentLhppBast.garansi']);
            $garansiMonths = $terminType === 'termin_2'
                ? $lhpp->parentLhppBast?->garansi?->garansi_months
                : $lhpp->garansi?->garansi_months;
            $bastLabel = BastDisplayLabel::bastLabel($terminType, $garansiMonths, false);
            $isFormLocked = $lhpp->isApprovalLocked();

            return $this->buildFormView($request, $lhpp, [
                'pageTitle' => $isFormLocked ? 'Lihat LHPP' : 'Edit LHPP',
                'pageDescription' => $isFormLocked
                    ? sprintf('Data %s PKM hanya dapat dilihat.', $bastLabel)
                    : sprintf('Pembaruan data %s PKM.', $bastLabel),
                'formTitle' => ($isFormLocked ? 'Lihat ' : 'Edit ').$bastLabel,
                'formAction' => route('pkm.lhpp.update', [
                    'nomorOrder' => $lhpp->nomor_order,
                    'termin' => $this->terminSlug($terminType),
                ]),
                'formMethod' => 'PATCH',
                'submitLabel' => 'Update',
                'isFormLocked' => $isFormLocked,
            ], $terminType, $lhpp->parentLhppBast);
        } catch (Throwable $exception) {
            $this->rethrowExpectedException($exception);
            Log::error('Failed to load PKM LHPP edit form.', [
                'status_code' => Response::HTTP_INTERNAL_SERVER_ERROR,
                'user_id' => $request->user()?->id,
                'nomor_order' => $nomorOrder,
                'termin_type' => $terminType,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Terjadi kesalahan saat memuat form edit LHPP PKM.');
        }
    }

    public function calculate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nomor_order' => ['required', 'exists:orders,nomor_order'],
            'item_source' => ['nullable', Rule::in([
                LhppBast::ITEM_SOURCE_HPP_SNAPSHOT,
                LhppBast::ITEM_SOURCE_MANUAL,
            ])],
            'material_rows' => ['nullable', 'array', 'max:100'],
            'material_rows.*.contract_item_id' => ['nullable', 'integer', 'exists:fabrication_construction_contracts,id'],
            'material_rows.*.jenis_item' => ['nullable', 'string', 'max:255'],
            'material_rows.*.kategori_item' => ['nullable', 'string', 'max:255'],
            'material_rows.*.name' => ['nullable', 'string', 'max:500'],
            'material_rows.*.volume' => ['nullable', 'regex:/^\d{1,12}(?:\.\d{1,3})?$/'],
            'material_rows.*.unit' => ['nullable', 'string', 'max:50'],
            'material_rows.*.unit_price' => ['nullable', 'string', 'max:50'],
            'service_rows' => ['nullable', 'array', 'max:100'],
            'service_rows.*.contract_item_id' => ['nullable', 'integer', 'exists:fabrication_construction_contracts,id'],
            'service_rows.*.jenis_item' => ['nullable', 'string', 'max:255'],
            'service_rows.*.kategori_item' => ['nullable', 'string', 'max:255'],
            'service_rows.*.name' => ['nullable', 'string', 'max:500'],
            'service_rows.*.volume' => ['nullable', 'regex:/^\d{1,12}(?:\.\d{1,3})?$/'],
            'service_rows.*.unit' => ['nullable', 'string', 'max:50'],
            'service_rows.*.unit_price' => ['nullable', 'string', 'max:50'],
        ]);

        if (($validated['item_source'] ?? LhppBast::ITEM_SOURCE_MANUAL) !== LhppBast::ITEM_SOURCE_MANUAL) {
            throw ValidationException::withMessages([
                'item_source' => 'Endpoint kalkulasi hanya digunakan untuk sumber item manual.',
            ]);
        }

        $order = Order::query()
            ->with('garansi:id,order_id,garansi_months')
            ->where('nomor_order', $validated['nomor_order'])
            ->firstOrFail();
        $isWithoutWarranty = (int) ($order->garansi?->garansi_months ?? -1) === 0;

        $calculation = $this->calculateRows(
            $validated['material_rows'] ?? [],
            $validated['service_rows'] ?? [],
            true,
            $isWithoutWarranty,
        );

        return response()->json($calculation);
    }

    public function store(StoreLhppBastRequest $request): RedirectResponse
    {
        $terminType = $this->normalizeTerminType($request->string('termin_type')->toString());
        $stagedImages = [];
        $stagedAttachment = null;
        $replacedAttachmentPath = null;
        $attachmentPersisted = false;

        try {
            [$order, $parentLhpp] = $this->resolveStoreContext(
                trim((string) $request->input('nomor_order')),
                $terminType,
            );

            abort_if(! $order, Response::HTTP_NOT_FOUND, 'Order tidak ditemukan atau HPP belum berstatus approved.');

            $purchaseOrder = $order->purchaseOrder;
            $approvedHpp = $terminType === 'termin_2'
                ? ($parentLhpp?->hpp ?: $order->latestApprovedHpp)
                : $order->latestApprovedHpp;
            abort_if(
                ! $approvedHpp,
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'BAST hanya dapat dibuat setelah HPP berstatus approved.'
            );
            [$tanggalMulaiPekerjaan, $tanggalSelesaiPekerjaan] = $this->resolveWorkDatesForBast(
                $order,
                $terminType,
                $parentLhpp,
                $request->date('tanggal_mulai_pekerjaan'),
                $request->date('tanggal_selesai_pekerjaan'),
            );
            $tipePekerjaan = $this->resolveTipePekerjaanForBast(
                $terminType,
                $parentLhpp,
                $request->input('tipe_pekerjaan'),
            );
            $isWithoutWarranty = $terminType === 'termin_1'
                && (int) ($order->garansi?->garansi_months ?? -1) === 0;
            $itemSource = $terminType === 'termin_2'
                ? ($parentLhpp?->item_source ?? LhppBast::ITEM_SOURCE_MANUAL)
                : $this->normalizeItemSource($request->input('item_source'));
            if ($terminType === 'termin_2' && $parentLhpp) {
                $calculation = $this->bastItemSnapshotService->fromParentBast($parentLhpp);
            } elseif ($itemSource === LhppBast::ITEM_SOURCE_HPP_SNAPSHOT) {
                $calculation = $this->bastItemSnapshotService->fromApprovedHpp($approvedHpp, $isWithoutWarranty);
            } else {
                $calculation = $this->calculateRows(
                    $request->input('material_rows', []),
                    $request->input('service_rows', []),
                    false,
                    $isWithoutWarranty,
                );
            }
            $qualityControlStatus = $terminType === 'termin_2' ? 'approved' : 'pending';
            $approvalPayload = $this->resolveApprovalPayload(
                $terminType,
                $calculation['totals'],
                $request->input('approval_flow', []),
                $isWithoutWarranty,
                $this->makeApprovalContext($order, $approvedHpp, $terminType, $tipePekerjaan),
            );
            $stagedImages = $this->stageUploadedImages($request, (string) $order->nomor_order, $terminType);
            $stagedAttachment = $this->stageUploadedAttachment($request, (string) $order->nomor_order, $terminType);
            $attachmentAttributes = $this->attachmentAttributes($stagedAttachment);

            $lhpp = DB::transaction(function () use (
                $order,
                $terminType,
                $parentLhpp,
                $approvedHpp,
                $purchaseOrder,
                $tipePekerjaan,
                $request,
                $tanggalMulaiPekerjaan,
                $tanggalSelesaiPekerjaan,
                $approvalPayload,
                $calculation,
                $qualityControlStatus,
                $itemSource,
                $stagedImages,
                $stagedAttachment,
                $attachmentAttributes,
                &$replacedAttachmentPath,
            ): LhppBast {
                $existingLhpp = LhppBast::query()
                    ->with('signatures')
                    ->where('order_id', $order->id)
                    ->where('termin_type', $terminType)
                    ->lockForUpdate()
                    ->first();

                if ($existingLhpp?->isApprovalLocked()) {
                    abort(
                        Response::HTTP_FORBIDDEN,
                        $stagedAttachment !== null
                            ? 'Lampiran PDF BAST tidak dapat diubah setelah proses tanda tangan dimulai.'
                            : 'BAST/LHPP tidak dapat diubah setelah proses tanda tangan dimulai.'
                    );
                }

                if ($stagedAttachment !== null) {
                    $replacedAttachmentPath = $existingLhpp?->attachment_pdf_path;
                }

                $lhpp = LhppBast::query()->updateOrCreate(
                    [
                        'order_id' => $order->id,
                        'termin_type' => $terminType,
                    ],
                    array_merge([
                        'item_source' => $itemSource,
                        'parent_lhpp_bast_id' => $terminType === 'termin_2' ? $parentLhpp?->id : null,
                        'hpp_id' => $approvedHpp->id,
                        'purchase_order_id' => $purchaseOrder?->id,
                        'nomor_order' => $order->nomor_order,
                        'notifikasi' => $order->notifikasi,
                        'purchase_order_number' => $purchaseOrder?->purchase_order_number,
                        'deskripsi_pekerjaan' => $order->nama_pekerjaan,
                        'tipe_pekerjaan' => $tipePekerjaan,
                        'vendor_work_type_section_id' => $this->resolveVendorSectionId($tipePekerjaan),
                        'unit_kerja' => $order->unit_kerja,
                        'seksi' => $order->seksi,
                        'tanggal_bast' => $request->date('tanggal_bast'),
                        'tanggal_mulai_pekerjaan' => $tanggalMulaiPekerjaan,
                        'tanggal_selesai_pekerjaan' => $tanggalSelesaiPekerjaan,
                        'approval_threshold' => $approvalPayload['approval_threshold'],
                        'approval_case' => $approvalPayload['approval_case'],
                        'approval_flow' => $approvalPayload['approval_flow'],
                        'approval_status' => LhppBast::APPROVAL_IN_REVIEW,
                        'nilai_hpp' => $approvedHpp->total_keseluruhan,
                        'material_items' => $calculation['material_rows'],
                        'service_items' => $calculation['service_rows'],
                        'subtotal_material' => $calculation['totals']['subtotal_material'],
                        'subtotal_jasa' => $calculation['totals']['subtotal_jasa'],
                        'total_aktual_biaya' => $calculation['totals']['total_aktual_biaya'],
                        'termin_1_nilai' => $calculation['totals']['termin_1_nilai'],
                        'termin_2_nilai' => $calculation['totals']['termin_2_nilai'],
                        'quality_control_status' => $qualityControlStatus,
                        'updated_by' => $request->user()?->id,
                        'created_by' => $existingLhpp?->created_by ?? $request->user()?->id,
                    ], $attachmentAttributes)
                );

                $this->syncParentTipePekerjaanIfMissing($terminType, $parentLhpp, $tipePekerjaan);
                $this->syncGaransiToTerminOne($terminType, $order, $lhpp);
                $this->assignBastDocumentNumber($lhpp, $parentLhpp, $request->date('tanggal_bast'));

                if (! $lhpp->hasApprovalStarted()) {
                    $this->syncBastSignaturesBeforeApprovalStarts($lhpp);
                }

                if ($this->shouldStartBastApproval($lhpp)) {
                    $this->signatureBuilder->ensureSignatures($lhpp);
                    $this->signatureBuilder->activateFirstSignature($lhpp);
                }

                foreach ($stagedImages as $image) {
                    $lhpp->images()->create($image + ['created_by' => $request->user()?->id]);
                }

                return $lhpp->refresh();
            });

            $attachmentPersisted = $stagedAttachment !== null;
            if ($attachmentPersisted && $replacedAttachmentPath !== $stagedAttachment['attachment_pdf_path']) {
                $this->deleteStoredAttachment($replacedAttachmentPath);
            }

            $lhpp->loadMissing(['garansi', 'parentLhppBast.garansi']);
            $garansiMonths = $terminType === 'termin_2'
                ? $lhpp->parentLhppBast?->garansi?->garansi_months
                : $lhpp->garansi?->garansi_months;

            return redirect()
                ->route('pkm.lhpp.index')
                ->with('status', sprintf(
                    '%s untuk order %s berhasil disimpan. Total aktual biaya Rp %s.',
                    BastDisplayLabel::bastLabel(
                        $terminType,
                        $garansiMonths,
                        BastDisplayLabel::isWithoutWarranty($garansiMonths),
                    ),
                    $lhpp->nomor_order,
                    number_format((float) $lhpp->total_aktual_biaya, 0, ',', '.'),
                ));
        } catch (ValidationException $exception) {
            Storage::disk('public')->delete(collect($stagedImages)->pluck('file_path')->all());
            if (! $attachmentPersisted) {
                $this->deleteStoredAttachment($stagedAttachment['attachment_pdf_path'] ?? null);
            }

            return back()
                ->withInput()
                ->withErrors($exception->errors());
        } catch (Throwable $exception) {
            Storage::disk('public')->delete(collect($stagedImages)->pluck('file_path')->all());
            if (! $attachmentPersisted) {
                $this->deleteStoredAttachment($stagedAttachment['attachment_pdf_path'] ?? null);
            }
            $this->rethrowExpectedException($exception);
            Log::error('Failed to store PKM LHPP form.', [
                'status_code' => Response::HTTP_INTERNAL_SERVER_ERROR,
                'user_id' => $request->user()?->id,
                'termin_type' => $terminType,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            return back()
                ->withInput()
                ->withErrors([
                    'form' => sprintf('Terjadi kesalahan saat menyimpan BAST %s.', $this->terminLabel($terminType)),
                ]);
        }
    }

    public function update(StoreLhppBastRequest $request, string $nomorOrder, string $termin): RedirectResponse
    {
        $terminType = $this->normalizeTerminType($termin);
        $stagedAttachment = null;
        $replacedAttachmentPath = null;
        $attachmentPersisted = false;

        try {
            $lhpp = $this->resolveLhppByOrderAndTermin($nomorOrder, $terminType);

            abort_if(! $lhpp, Response::HTTP_NOT_FOUND, 'Data BAST tidak ditemukan.');

            if ($lhpp->isApprovalLocked()) {
                Log::warning('Blocked update to signed BAST/LHPP document.', [
                    'status_code' => Response::HTTP_FORBIDDEN,
                    'user_id' => $request->user()?->id,
                    'lhpp_bast_id' => $lhpp->id,
                    'nomor_order' => $lhpp->nomor_order,
                    'termin_type' => $lhpp->termin_type,
                ]);

                abort(Response::HTTP_FORBIDDEN, 'BAST/LHPP tidak dapat diubah setelah proses tanda tangan dimulai.');
            }

            [$order, $parentLhpp] = $this->resolveUpdateContext($lhpp, $terminType);

            $purchaseOrder = $order->purchaseOrder;
            $approvedHpp = $terminType === 'termin_2'
                ? ($parentLhpp?->hpp ?: $order->latestApprovedHpp)
                : ($lhpp->hpp ?: $order->latestApprovedHpp);
            abort_if(
                ! $approvedHpp,
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'BAST hanya dapat dibuat setelah HPP berstatus approved.'
            );
            [$tanggalMulaiPekerjaan, $tanggalSelesaiPekerjaan] = $this->resolveWorkDatesForBast(
                $order,
                $terminType,
                $parentLhpp,
                $request->date('tanggal_mulai_pekerjaan'),
                $request->date('tanggal_selesai_pekerjaan'),
            );
            $requestedTipePekerjaan = $request->input('tipe_pekerjaan');

            if (blank($requestedTipePekerjaan) && filled($lhpp->tipe_pekerjaan)) {
                $requestedTipePekerjaan = $lhpp->tipe_pekerjaan;
            }

            if (blank($requestedTipePekerjaan) && filled($parentLhpp?->tipe_pekerjaan)) {
                $requestedTipePekerjaan = $parentLhpp->tipe_pekerjaan;
            }

            $tipePekerjaan = $this->resolveTipePekerjaanForBast(
                $terminType,
                $parentLhpp,
                $requestedTipePekerjaan,
            );
            $isWithoutWarranty = $terminType === 'termin_1'
                && (int) ($order->garansi?->garansi_months ?? -1) === 0;
            $requestedItemSource = $this->normalizeItemSource(
                $request->validated('item_source') ?? $lhpp->item_source ?? LhppBast::ITEM_SOURCE_MANUAL
            );
            $itemSource = $terminType === 'termin_2'
                ? ($parentLhpp?->item_source ?? LhppBast::ITEM_SOURCE_MANUAL)
                : $requestedItemSource;

            if ($terminType === 'termin_1'
                && $itemSource !== $lhpp->item_source
                && ! $lhpp->canChangeItemSource()) {
                abort(
                    Response::HTTP_FORBIDDEN,
                    'Sumber item BAST tidak dapat diubah setelah Quality Control atau proses approval dimulai.'
                );
            }

            if ($terminType === 'termin_2' && $parentLhpp) {
                $calculation = $this->bastItemSnapshotService->fromParentBast($parentLhpp);
            } elseif ($itemSource === LhppBast::ITEM_SOURCE_HPP_SNAPSHOT) {
                $calculation = $this->bastItemSnapshotService->fromApprovedHpp($approvedHpp, $isWithoutWarranty);
            } else {
                $calculation = $this->calculateRows(
                    $request->input('material_rows', []),
                    $request->input('service_rows', []),
                    false,
                    $isWithoutWarranty,
                );
            }
            $approvalPayload = $this->resolveApprovalPayload(
                $terminType,
                $calculation['totals'],
                $request->input('approval_flow', []),
                $isWithoutWarranty,
                $this->makeApprovalContext($order, $approvedHpp, $terminType, $tipePekerjaan),
            );
            $stagedAttachment = $this->stageUploadedAttachment($request, (string) $order->nomor_order, $terminType);
            $attachmentAttributes = $this->attachmentAttributes($stagedAttachment);
            $lhpp = DB::transaction(function () use (
                $lhpp,
                $order,
                $terminType,
                $parentLhpp,
                $approvedHpp,
                $purchaseOrder,
                $tipePekerjaan,
                $request,
                $tanggalMulaiPekerjaan,
                $tanggalSelesaiPekerjaan,
                $approvalPayload,
                $calculation,
                $itemSource,
                $stagedAttachment,
                $attachmentAttributes,
                &$replacedAttachmentPath,
            ): LhppBast {
                $lhpp = LhppBast::query()
                    ->with('signatures')
                    ->lockForUpdate()
                    ->findOrFail($lhpp->getKey());

                abort_if(
                    $lhpp->isApprovalLocked(),
                    Response::HTTP_FORBIDDEN,
                    'BAST/LHPP tidak dapat diubah setelah proses tanda tangan dimulai.'
                );

                if ($terminType === 'termin_1'
                    && $itemSource !== $lhpp->item_source
                    && ! $lhpp->canChangeItemSource()) {
                    abort(
                        Response::HTTP_FORBIDDEN,
                        'Sumber item BAST tidak dapat diubah setelah Quality Control atau proses approval dimulai.'
                    );
                }

                $approvalStarted = $lhpp->hasApprovalStarted();

                if ($stagedAttachment !== null) {
                    $replacedAttachmentPath = $lhpp->attachment_pdf_path;
                }

                $lhpp->fill(array_merge([
                    'order_id' => $order->id,
                    'termin_type' => $terminType,
                    'item_source' => $itemSource,
                    'parent_lhpp_bast_id' => $terminType === 'termin_2' ? $parentLhpp?->id : null,
                    'hpp_id' => $approvedHpp->id,
                    'purchase_order_id' => $purchaseOrder?->id,
                    'nomor_order' => $order->nomor_order,
                    'notifikasi' => $order->notifikasi,
                    'purchase_order_number' => $purchaseOrder?->purchase_order_number,
                    'deskripsi_pekerjaan' => $order->nama_pekerjaan,
                    'tipe_pekerjaan' => $tipePekerjaan,
                    'vendor_work_type_section_id' => $this->resolveVendorSectionId($tipePekerjaan),
                    'unit_kerja' => $order->unit_kerja,
                    'seksi' => $order->seksi,
                    'tanggal_bast' => $request->date('tanggal_bast'),
                    'tanggal_mulai_pekerjaan' => $tanggalMulaiPekerjaan,
                    'tanggal_selesai_pekerjaan' => $tanggalSelesaiPekerjaan,
                    'approval_threshold' => $approvalStarted ? $lhpp->approval_threshold : $approvalPayload['approval_threshold'],
                    'approval_case' => $approvalStarted ? $lhpp->approval_case : $approvalPayload['approval_case'],
                    'approval_flow' => $approvalStarted ? $lhpp->approval_flow : $approvalPayload['approval_flow'],
                    'approval_status' => $approvalStarted ? $lhpp->approval_status : LhppBast::APPROVAL_IN_REVIEW,
                    'nilai_hpp' => $approvedHpp->total_keseluruhan,
                    'material_items' => $calculation['material_rows'],
                    'service_items' => $calculation['service_rows'],
                    'subtotal_material' => $calculation['totals']['subtotal_material'],
                    'subtotal_jasa' => $calculation['totals']['subtotal_jasa'],
                    'total_aktual_biaya' => $calculation['totals']['total_aktual_biaya'],
                    'termin_1_nilai' => $calculation['totals']['termin_1_nilai'],
                    'termin_2_nilai' => $calculation['totals']['termin_2_nilai'],
                    'quality_control_status' => $terminType === 'termin_2'
                        ? 'approved'
                        : $lhpp->quality_control_status,
                    'updated_by' => $request->user()?->id,
                ], $attachmentAttributes));

                $lhpp->save();
                $this->syncParentTipePekerjaanIfMissing($terminType, $parentLhpp, $tipePekerjaan);
                $this->syncGaransiToTerminOne($terminType, $order, $lhpp);
                $this->assignBastDocumentNumber($lhpp, $parentLhpp, $request->date('tanggal_bast'));

                if (! $lhpp->hasApprovalStarted()) {
                    $this->syncBastSignaturesBeforeApprovalStarts($lhpp);
                }

                if ($this->shouldStartBastApproval($lhpp)) {
                    $this->signatureBuilder->ensureSignatures($lhpp);
                    $this->signatureBuilder->activateFirstSignature($lhpp);
                }

                return $lhpp->refresh();
            });

            $attachmentPersisted = $stagedAttachment !== null;
            if ($attachmentPersisted && $replacedAttachmentPath !== $stagedAttachment['attachment_pdf_path']) {
                $this->deleteStoredAttachment($replacedAttachmentPath);
            }

            $this->storeUploadedImages($request, $lhpp);
            $lhpp->loadMissing(['garansi', 'parentLhppBast.garansi']);
            $garansiMonths = $terminType === 'termin_2'
                ? $lhpp->parentLhppBast?->garansi?->garansi_months
                : $lhpp->garansi?->garansi_months;

            return redirect()
                ->route('pkm.lhpp.index')
                ->with('status', sprintf(
                    '%s untuk order %s berhasil diperbarui.',
                    BastDisplayLabel::bastLabel(
                        $terminType,
                        $garansiMonths,
                        BastDisplayLabel::isWithoutWarranty($garansiMonths),
                    ),
                    $lhpp->nomor_order,
                ));
        } catch (ValidationException $exception) {
            if (! $attachmentPersisted) {
                $this->deleteStoredAttachment($stagedAttachment['attachment_pdf_path'] ?? null);
            }

            return back()
                ->withInput()
                ->withErrors($exception->errors());
        } catch (Throwable $exception) {
            if (! $attachmentPersisted) {
                $this->deleteStoredAttachment($stagedAttachment['attachment_pdf_path'] ?? null);
            }

            if ($exception instanceof HttpExceptionInterface) {
                throw $exception;
            }

            Log::error('Failed to update PKM LHPP form.', [
                'status_code' => Response::HTTP_INTERNAL_SERVER_ERROR,
                'user_id' => $request->user()?->id,
                'nomor_order' => $nomorOrder,
                'termin_type' => $terminType,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            return back()
                ->withInput()
                ->withErrors([
                    'form' => sprintf('Terjadi kesalahan saat memperbarui BAST %s.', $this->terminLabel($terminType)),
                ]);
        }
    }

    public function destroy(Request $request, string $nomorOrder, string $termin): RedirectResponse
    {
        $terminType = $this->normalizeTerminType($termin);

        try {
            $lhpp = $this->resolveLhppByOrderAndTermin($nomorOrder, $terminType);

            abort_if(! $lhpp, Response::HTTP_NOT_FOUND, 'Data BAST tidak ditemukan.');

            $hasLockedChild = $terminType === 'termin_1'
                && $lhpp->childLhppBasts()
                    ->where(function ($query): void {
                        $query
                            ->where('approval_status', LhppBast::APPROVAL_REJECTED)
                            ->orWhereHas('signatures', function ($signatureQuery): void {
                                $signatureQuery->where('status', LhppBastSignature::STATUS_SIGNED);
                            });
                    })
                    ->exists();

            $isRejected = $lhpp->approval_status === LhppBast::APPROVAL_REJECTED;

            if (! $isRejected && ($lhpp->isApprovalLocked() || $hasLockedChild)) {
                Log::warning('Blocked deletion of signed BAST/LHPP document.', [
                    'status_code' => Response::HTTP_FORBIDDEN,
                    'user_id' => $request->user()?->id,
                    'lhpp_bast_id' => $lhpp->id,
                    'nomor_order' => $lhpp->nomor_order,
                    'termin_type' => $lhpp->termin_type,
                    'has_locked_child' => $hasLockedChild,
                ]);

                abort(Response::HTTP_FORBIDDEN, 'BAST/LHPP tidak dapat dihapus setelah proses approval menghasilkan keputusan.');
            }

            $nomorOrder = $lhpp->nomor_order;
            $lhpp->loadMissing(['garansi', 'parentLhppBast.garansi']);
            $garansiMonths = $terminType === 'termin_2'
                ? $lhpp->parentLhppBast?->garansi?->garansi_months
                : $lhpp->garansi?->garansi_months;
            $bastLabel = BastDisplayLabel::bastLabel(
                $terminType,
                $garansiMonths,
                BastDisplayLabel::isWithoutWarranty($garansiMonths),
            );
            $this->bastDeletionService->delete($lhpp);

            return redirect()
                ->route('pkm.lhpp.index')
                ->with('status', sprintf(
                    '%s untuk order %s berhasil dihapus. Anda dapat membuat BAST baru untuk order tersebut.',
                    $bastLabel,
                    $nomorOrder,
                ));
        } catch (Throwable $exception) {
            if ($exception instanceof HttpExceptionInterface) {
                throw $exception;
            }

            Log::error('Failed to delete PKM LHPP.', [
                'status_code' => Response::HTTP_INTERNAL_SERVER_ERROR,
                'user_id' => $request->user()?->id,
                'nomor_order' => $nomorOrder,
                'termin_type' => $terminType,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            return back()->withErrors([
                'form' => 'Terjadi kesalahan saat menghapus data LHPP.',
            ]);
        }
    }

    public function pdf(Request $request, string $nomorOrder, string $termin)
    {
        $terminType = $this->normalizeTerminType($termin);

        try {
            $lhpp = $this->resolveLhppByOrderAndTermin($nomorOrder, $terminType);

            abort_if(! $lhpp, Response::HTTP_NOT_FOUND, 'Data BAST tidak ditemukan.');

            $lhpp->loadMissing([
                'images',
                'garansi',
                'signatures.signer:id,name,inisial',
                'parentLhppBast.images',
                'parentLhppBast.garansi',
                'parentLhppBast.signatures.signer:id,name,inisial',
                'parentLhppBast.purchaseOrder:id,order_id,purchase_order_number',
                'parentLhppBast.order.purchaseOrder:id,order_id,purchase_order_number',
                'hpp.order',
                'hpp.outlineAgreement.unitWork.department',
                'hpp.creator',
                'hpp.signatures.signer:id,name,inisial',
                'purchaseOrder:id,order_id,purchase_order_number',
                'order.purchaseOrder:id,order_id,purchase_order_number',
                'order.latestApprovedHpp.order',
                'order.latestApprovedHpp.outlineAgreement.unitWork.department',
                'order.latestApprovedHpp.creator',
                'order.latestApprovedHpp.signatures.signer:id,name,inisial',
            ]);

            $finalDocumentSignature = $lhpp->finalSignedDocumentSignature();

            if ($finalDocumentSignature?->hasUploadedSignedDocument()) {
                abort_unless(
                    Storage::disk('public')->exists($finalDocumentSignature->signed_document_path),
                    Response::HTTP_NOT_FOUND
                );

                return response()->file(
                    Storage::disk('public')->path($finalDocumentSignature->signed_document_path),
                    [
                        'Content-Type' => $finalDocumentSignature->signed_document_mime_type
                            ?: (Storage::disk('public')->mimeType($finalDocumentSignature->signed_document_path) ?: 'application/octet-stream'),
                        'Content-Disposition' => sprintf(
                            'inline; filename="%s"',
                            $finalDocumentSignature->signed_document_original_name
                                ?: basename($finalDocumentSignature->signed_document_path)
                        ),
                    ],
                );
            }

            $attachmentPath = $this->bastPdfAttachmentService->pdfPath($lhpp);
            $attachedHpp = $lhpp->hpp ?: $lhpp->order?->latestApprovedHpp;
            $terminOne = $terminType === 'termin_2' ? $lhpp->parentLhppBast : null;
            $terminOneSignedSource = $terminOne ? $this->finalSignedMergeSource($terminOne) : null;
            $terminOneAttachmentPath = ($terminOne && $terminOneSignedSource === null)
                ? $this->bastPdfAttachmentService->pdfPath($terminOne)
                : null;
            $hppSignedSource = $attachedHpp ? $this->finalSignedMergeSource($attachedHpp) : null;

            $generatedFilename = BastDisplayLabel::generatedBastPdfFilename(
                $lhpp->nomor_order,
                $terminType,
                $terminType === 'termin_2'
                    ? $lhpp->parentLhppBast?->garansi?->garansi_months
                    : $lhpp->garansi?->garansi_months,
            );

            $pdfCache = app(\App\Services\Pdf\GeneratedPdfCache::class);
            $bundleRevision = hash('sha256', serialize([
                1,
                $pdfCache->bastSingleRevision($lhpp),
                $pdfCache->fileRevision($attachmentPath),
                $terminOne ? $pdfCache->bastSingleRevision($terminOne) : null,
                $pdfCache->fileRevision($terminOneAttachmentPath),
                $attachedHpp ? $pdfCache->hppRevision($attachedHpp) : null,
            ]));
            $isFinal = $lhpp->approval_status === LhppBast::APPROVAL_APPROVED
                && ($terminOne === null || $terminOne->approval_status === LhppBast::APPROVAL_APPROVED)
                && ($attachedHpp === null || $attachedHpp->status === Hpp::STATUS_APPROVED);

            return $pdfCache->inlineResponse(
                $request,
                'bast-bundle',
                $bundleRevision,
                $generatedFilename,
                function () use (
                    $pdfCache,
                    $lhpp,
                    $attachmentPath,
                    $terminOne,
                    $terminOneSignedSource,
                    $terminOneAttachmentPath,
                    $attachedHpp,
                    $hppSignedSource,
                ): string {
                    $bastPdf = $pdfCache->rememberBinary(
                        'bast-single',
                        $pdfCache->bastSingleRevision($lhpp),
                        fn (): string => Pdf::loadView('pkm.lhpp.pdf', [
                            'lhpp' => $lhpp,
                            'materialItems' => collect($lhpp->material_items ?? []),
                            'serviceItems' => collect($lhpp->service_items ?? []),
                        ])->setPaper('a4', 'portrait')->output(),
                        isFinal: $lhpp->approval_status === LhppBast::APPROVAL_APPROVED,
                    );

                    $sources = [['type' => 'string', 'content' => $bastPdf]];
                    if ($attachmentPath !== null) {
                        $sources[] = ['type' => 'file', 'path' => $attachmentPath];
                    }

                    if ($terminOne) {
                        if ($terminOneSignedSource !== null) {
                            $sources[] = $terminOneSignedSource;
                        } else {
                            $terminOnePdf = $pdfCache->rememberBinary(
                                'bast-single',
                                $pdfCache->bastSingleRevision($terminOne),
                                fn (): string => Pdf::loadView('pkm.lhpp.pdf', [
                                    'lhpp' => $terminOne,
                                    'materialItems' => collect($terminOne->material_items ?? []),
                                    'serviceItems' => collect($terminOne->service_items ?? []),
                                ])->setPaper('a4', 'portrait')->output(),
                                isFinal: $terminOne->approval_status === LhppBast::APPROVAL_APPROVED,
                            );
                            $sources[] = ['type' => 'string', 'content' => $terminOnePdf];
                        }

                        if ($terminOneAttachmentPath !== null) {
                            $sources[] = ['type' => 'file', 'path' => $terminOneAttachmentPath];
                        }
                    }

                    if ($attachedHpp) {
                        if ($hppSignedSource !== null) {
                            $sources[] = $hppSignedSource;
                        } else {
                            $hppPdf = $pdfCache->rememberBinary(
                                'hpp-single',
                                $pdfCache->hppRevision($attachedHpp),
                                fn (): string => Pdf::loadView('admin.hpp.hpppdf', [
                                    'hpp' => $attachedHpp,
                                ])->setPaper('a4', 'landscape')->output(),
                                isFinal: $attachedHpp->status === Hpp::STATUS_APPROVED,
                            );
                            $sources[] = ['type' => 'string', 'content' => $hppPdf];
                        }
                    }

                    return count($sources) > 1
                        ? app(PdfMergeService::class)->mergeSources($sources, context: ['controller' => static::class])
                        : $bastPdf;
                },
                isFinal: $isFinal,
                headers: $this->pdfInlineHeaders($generatedFilename),
            );
        } catch (Throwable $exception) {
            $this->rethrowExpectedException($exception);
            Log::error('Failed to generate PKM LHPP PDF.', [
                'status_code' => Response::HTTP_INTERNAL_SERVER_ERROR,
                'user_id' => $request->user()?->id,
                'nomor_order' => $nomorOrder,
                'termin_type' => $terminType,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Terjadi kesalahan saat membuat PDF LHPP PKM.');
        }
    }

    public function diropsSignedDocument(int $lhppId): Response
    {
        $lhpp = LhppBast::query()->findOrFail($lhppId);
        $signature = $this->resolveDiropsSignature($lhpp);

        abort_unless($signature?->hasUploadedSignedDocument(), Response::HTTP_NOT_FOUND);
        abort_unless(Storage::disk('public')->exists($signature->signed_document_path), Response::HTTP_NOT_FOUND);

        return response()->file(
            Storage::disk('public')->path($signature->signed_document_path),
            [
                'Content-Type' => $signature->signed_document_mime_type ?: (Storage::disk('public')->mimeType($signature->signed_document_path) ?: 'application/octet-stream'),
                'Content-Disposition' => 'inline; filename="'.$this->safeFilename(
                    $signature->signed_document_original_name ?: basename($signature->signed_document_path)
                ).'"',
            ],
        );
    }

    public function uploadDiropsSignedDocument(UploadBastDiropsSignedDocumentRequest $request, int $lhppId): RedirectResponse
    {
        $lhpp = LhppBast::query()->findOrFail($lhppId);
        $lhpp->loadMissing(['garansi', 'parentLhppBast.garansi']);
        $signature = $this->resolvePendingDiropsSignature($lhpp);
        $garansiMonths = $lhpp->termin_type === 'termin_2'
            ? $lhpp->parentLhppBast?->garansi?->garansi_months
            : $lhpp->garansi?->garansi_months;
        $bastLabel = BastDisplayLabel::bastLabel($lhpp->termin_type, $garansiMonths, false);

        if (! $signature) {
            throw ValidationException::withMessages([
                'signed_document' => 'Upload dokumen hanya tersedia saat tahap DIROPS BAST sedang aktif.',
            ]);
        }

        $file = $request->file('signed_document');
        $storedPath = $file->storeAs(
            'bast/dirops-signed/'.$lhpp->nomor_order.'/'.$lhpp->termin_type,
            'dirops-signed-'.now()->format('YmdHis').'-'.Str::uuid().'.'.$file->getClientOriginalExtension(),
            'public',
        );

        try {
            $processed = DB::transaction(function () use ($request, $signature, $file, $storedPath): bool {
                $lockedSignature = LhppBastSignature::query()
                    ->whereKey($signature->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedSignature->isSigned()) {
                    return false;
                }

                abort_unless(
                    $lockedSignature->isPending() && $lockedSignature->role_key === 'dirops',
                    Response::HTTP_CONFLICT,
                    'Tahap DIROPS BAST tidak lagi aktif.'
                );

                $lockedSignature->update([
                    'status' => LhppBastSignature::STATUS_SIGNED,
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
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($storedPath);

            throw $exception;
        }

        if (! $processed) {
            Storage::disk('public')->delete($storedPath);

            return redirect()
                ->route('pkm.lhpp.index')
                ->with('status', sprintf(
                    'Dokumen final DIROPS %s untuk order %s sudah pernah diunggah.',
                    $bastLabel,
                    $lhpp->nomor_order,
                ));
        }

        return redirect()
            ->route('pkm.lhpp.index')
            ->with('status', sprintf(
                'Dokumen final DIROPS %s untuk order %s berhasil diunggah.',
                $bastLabel,
                $lhpp->nomor_order,
            ));
    }

    public function regenerateActiveApprovalToken(int $lhppId): RedirectResponse
    {
        $lhpp = LhppBast::query()->findOrFail($lhppId);
        $signature = $this->resolveCurrentPendingSignature($lhpp);

        if (! $signature) {
            throw ValidationException::withMessages([
                'approval' => 'Tidak ada step approval BAST aktif yang bisa diperbarui tokennya.',
            ]);
        }

        if (! $signature->tokenExpired()) {
            throw ValidationException::withMessages([
                'approval' => 'Token approval BAST aktif belum kedaluwarsa.',
            ]);
        }

        $this->signatureBuilder->issueToken($signature);

        return redirect()
            ->route('pkm.lhpp.index')
            ->with('status', sprintf(
                'Token approval BAST untuk order %s berhasil diperbarui.',
                $lhpp->nomor_order,
            ));
    }

    public function resendActiveApproval(int $lhppId): RedirectResponse
    {
        $lhpp = LhppBast::query()->findOrFail($lhppId);
        $signature = $this->resolveCurrentPendingSignature($lhpp);

        abort_unless(
            $signature && ! $signature->tokenExpired() && $signature->approvalUrl(),
            Response::HTTP_CONFLICT,
            'Tidak ada link approval BAST/LHPP aktif yang dapat dikirim ulang.'
        );

        if (! $this->approvalNotificationService->sendBast($signature, true)) {
            abort(Response::HTTP_BAD_GATEWAY, 'Email approval BAST/LHPP gagal dikirim.');
        }

        return back()->with('status', sprintf(
            'Link approval BAST/LHPP berhasil dikirim ulang ke %s.',
            $signature->signer?->email ?: 'email approver',
        ));
    }

    public function resendAllActiveApprovals(): RedirectResponse
    {
        $claim = $this->bulkResendCooldownService
            ->acquire(PkmBulkResendCooldownService::DOCUMENT_BAST);

        if (! $claim['allowed']) {
            return back()->with('error', sprintf(
                'Resend Semua BAST/LHPP hanya dapat dilakukan sekali setiap 24 jam. Tombol tersedia kembali pada %s.',
                $claim['available_at']->format('d/m/Y H:i'),
            ));
        }

        try {
            $result = $this->bulkNotificationService->resendActiveBastApprovals();
        } catch (Throwable $exception) {
            $this->bulkResendCooldownService->release(
                PkmBulkResendCooldownService::DOCUMENT_BAST,
                $claim['claimed_at'],
            );

            throw $exception;
        }

        if ($result['sent'] === 0) {
            $this->bulkResendCooldownService->release(
                PkmBulkResendCooldownService::DOCUMENT_BAST,
                $claim['claimed_at'],
            );
        }

        return back()->with('status', $this->bulkNotificationService->resultMessage('BAST/LHPP', $result));
    }

    /**
     * @return array{type: string, path?: string, content?: string}|null
     */
    private function finalSignedMergeSource(Hpp|LhppBast $document): ?array
    {
        $finalDocumentSignature = $document->finalSignedDocumentSignature();

        if (! $finalDocumentSignature?->hasUploadedSignedDocument()) {
            return null;
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($finalDocumentSignature->signed_document_path)) {
            return null;
        }

        $path = $disk->path($finalDocumentSignature->signed_document_path);
        $mime = $finalDocumentSignature->signed_document_mime_type
            ?: $disk->mimeType($finalDocumentSignature->signed_document_path);
        $source = app(PdfMergeService::class)->fileToMergeSource($path, $mime);

        abort_if(
            $source === null,
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'Dokumen final harus berupa PDF.'
        );

        return $source;
    }

    private function finalSignedPdfOutput(Hpp|LhppBast $document): ?string
    {
        $finalDocumentSignature = $document->finalSignedDocumentSignature();

        if (! $finalDocumentSignature?->hasUploadedSignedDocument()) {
            return null;
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($finalDocumentSignature->signed_document_path)) {
            return null;
        }

        $path = $disk->path($finalDocumentSignature->signed_document_path);
        $mime = $finalDocumentSignature->signed_document_mime_type
            ?: $disk->mimeType($finalDocumentSignature->signed_document_path);
        $pdfOutput = app(PdfMergeService::class)->fileToPdfOutput($path, $mime);

        abort_if(
            $pdfOutput === null,
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'Dokumen final harus berupa PDF.'
        );

        return $pdfOutput;
    }

    /**
     * @param  array<int, string>  $pdfOutputs
     */
    private function mergePdfOutputs(array $pdfOutputs): string
    {
        return app(PdfMergeService::class)->merge($pdfOutputs, context: [
            'controller' => static::class,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function pdfInlineHeaders(string $filename): array
    {
        return [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('inline; filename="%s"', $filename),
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ];
    }

    private function resolvePendingDiropsSignature(LhppBast $lhpp): ?LhppBastSignature
    {
        $lhpp->loadMissing('signatures');

        return $lhpp->signatures->first(function (LhppBastSignature $signature): bool {
            return $signature->role_key === 'dirops' && $signature->isPending();
        });
    }

    private function resolveCurrentPendingSignature(LhppBast $lhpp): ?LhppBastSignature
    {
        $lhpp->loadMissing('signatures');

        return $lhpp->signatures->first(function (LhppBastSignature $signature): bool {
            return $signature->isPending();
        });
    }

    private function resolveDiropsSignature(LhppBast $lhpp): ?LhppBastSignature
    {
        $lhpp->loadMissing('signatures');

        return $lhpp->signatures->first(function (LhppBastSignature $signature): bool {
            return $signature->role_key === 'dirops';
        });
    }

    private function safeFilename(?string $filename): string
    {
        $filename = trim((string) $filename);

        return $filename !== '' ? str_replace('"', '', $filename) : 'document';
    }

    private function eligibleOrders(?int $exceptOrderId = null): Collection
    {
        $existingOrderIds = LhppBast::query()
            ->where('termin_type', 'termin_1')
            ->when($exceptOrderId !== null, fn ($query) => $query->where('order_id', '!=', $exceptOrderId))
            ->pluck('order_id');

        return Order::query()
            ->with([
                'latestApprovedHpp' => fn ($query) => $query->select([
                    'hpps.id',
                    'hpps.order_id',
                    'hpps.outline_agreement_id',
                    'hpps.approval_case',
                    'hpps.total_keseluruhan',
                    'hpps.item_groups',
                ]),
                'purchaseOrder:id,order_id,hpp_id,purchase_order_number,target_penyelesaian,progress_pekerjaan,tanggal_mulai_pekerjaan,tanggal_selesai_pekerjaan,created_at,updated_at',
                'initialWork:id,order_id,target_penyelesaian,progress_pekerjaan,tanggal_mulai_pekerjaan,tanggal_selesai_pekerjaan,created_at,updated_at',
                'garansi:id,order_id,garansi_months',
            ])
            ->where(function ($query): void {
                $query
                    ->whereHas('purchaseOrder', function ($purchaseOrderQuery): void {
                        $purchaseOrderQuery
                            ->whereNotNull('purchase_order_number')
                            ->whereRaw("TRIM(purchase_order_number) <> ''")
                            ->where('progress_pekerjaan', 100);
                    })
                    ->orWhereHas('initialWork', function ($initialWorkQuery): void {
                        $initialWorkQuery->where('progress_pekerjaan', 100);
                    });
            })
            ->whereHas('latestApprovedHpp')
            ->whereHas('garansi')
            ->when($existingOrderIds->isNotEmpty(), fn ($query) => $query->whereNotIn('id', $existingOrderIds))
            ->latest('id')
            ->get([
                'id',
                'nomor_order',
                'notifikasi',
                'nama_pekerjaan',
                'unit_kerja',
                'seksi',
            ]);
    }

    private function resolveEligibleOrder(mixed $nomorOrder, ?int $exceptOrderId = null): ?Order
    {
        return $this->eligibleOrders($exceptOrderId)->firstWhere('nomor_order', trim((string) $nomorOrder));
    }

    /**
     * @return array{0: Order|null, 1: LhppBast|null}
     */
    private function resolveStoreContext(string $nomorOrder, string $terminType): array
    {
        if ($terminType === 'termin_2') {
            $parentLhpp = $this->resolveLhppByOrderAndTermin($nomorOrder, 'termin_1');

            if (! $parentLhpp || ($parentLhpp->termin1_status ?? 'belum') !== 'sudah') {
                return [null, null];
            }

            if ((int) ($parentLhpp->garansi?->garansi_months ?? -1) === 0) {
                return [null, null];
            }

            return [$this->loadOrderWithRelations($parentLhpp->order), $parentLhpp];
        }

        return [$this->resolveEligibleOrder($nomorOrder), null];
    }

    /**
     * @return array{0: Order, 1: LhppBast|null}
     */
    private function resolveUpdateContext(LhppBast $lhpp, string $terminType): array
    {
        if ($terminType === 'termin_2') {
            $parentLhpp = $lhpp->parentLhppBast ?: $this->resolveLhppByOrderAndTermin($lhpp->nomor_order, 'termin_1');

            abort_if(! $parentLhpp, Response::HTTP_NOT_FOUND, 'BAST Termin 1 tidak ditemukan.');
            abort_if((int) ($parentLhpp->garansi?->garansi_months ?? -1) === 0, Response::HTTP_BAD_REQUEST, 'BAST Termin 2 tidak diperlukan untuk order tanpa garansi.');

            return [$this->loadOrderWithRelations($parentLhpp->order), $parentLhpp];
        }

        return [$this->loadOrderWithRelations($lhpp->order), null];
    }

    private function loadOrderWithRelations(?Order $order): ?Order
    {
        if (! $order) {
            return null;
        }

        return $order->loadMissing([
            'latestApprovedHpp' => fn ($query) => $query->select([
                'hpps.id',
                'hpps.order_id',
                'hpps.outline_agreement_id',
                'hpps.approval_case',
                'hpps.total_keseluruhan',
                'hpps.item_groups',
            ]),
            'purchaseOrder:id,order_id,hpp_id,purchase_order_number,target_penyelesaian,progress_pekerjaan,tanggal_mulai_pekerjaan,tanggal_selesai_pekerjaan,created_at,updated_at',
            'initialWork:id,order_id,target_penyelesaian,progress_pekerjaan,tanggal_mulai_pekerjaan,tanggal_selesai_pekerjaan,created_at,updated_at',
            'garansi:id,order_id,garansi_months',
        ]);
    }

    private function resolveLhppByOrderAndTermin(string $nomorOrder, string $terminType): ?LhppBast
    {
        return LhppBast::query()
            ->with(['order', 'hpp', 'parentLhppBast.hpp', 'parentLhppBast.images', 'terminTwo', 'images', 'garansi', 'signatures'])
            ->where('nomor_order', $nomorOrder)
            ->where('termin_type', $terminType)
            ->first();
    }

    private function resolveJobSource(Order $order): mixed
    {
        $purchaseOrder = $order->purchaseOrder;

        if ($purchaseOrder && filled($purchaseOrder->purchase_order_number)) {
            return $purchaseOrder;
        }

        return $order->initialWork ?: $purchaseOrder;
    }

    /**
     * @return array{0: mixed, 1: mixed}
     */
    private function resolveWorkDatesForBast(Order $order, string $terminType, ?LhppBast $parentLhpp, mixed $fallbackStartDate, mixed $fallbackFinishDate): array
    {
        if ($terminType === 'termin_2' && $parentLhpp) {
            return [
                $fallbackStartDate ?: $parentLhpp->tanggal_mulai_pekerjaan,
                $fallbackFinishDate ?: $parentLhpp->tanggal_selesai_pekerjaan,
            ];
        }

        $jobSource = $this->resolveJobSource($order);

        return [
            $fallbackStartDate ?: $this->resolveJobStartDate($jobSource),
            $fallbackFinishDate ?: $this->resolveJobFinishDate($jobSource),
        ];
    }

    private function resolveTipePekerjaanForBast(string $terminType, ?LhppBast $parentLhpp, mixed $requestedValue): string
    {
        $requested = trim((string) $requestedValue);

        if ($requested !== '') {
            return $requested;
        }

        if ($terminType === 'termin_2' && filled($parentLhpp?->tipe_pekerjaan)) {
            return (string) $parentLhpp->tipe_pekerjaan;
        }

        return '';
    }

    private function syncParentTipePekerjaanIfMissing(string $terminType, ?LhppBast $parentLhpp, string $tipePekerjaan): void
    {
        if ($terminType !== 'termin_2' || ! $parentLhpp || filled($parentLhpp->tipe_pekerjaan) || blank($tipePekerjaan)) {
            return;
        }

        $parentLhpp->forceFill([
            'tipe_pekerjaan' => $tipePekerjaan,
        ])->save();
    }

    private function syncGaransiToTerminOne(string $terminType, Order $order, LhppBast $lhpp): void
    {
        if ($terminType !== 'termin_1') {
            return;
        }

        Garansi::query()
            ->where('order_id', $order->id)
            ->whereNull('lhpp_bast_id')
            ->update(['lhpp_bast_id' => $lhpp->id]);
    }

    private function mapOrderOption(Order $order): array
    {
        $jobSource = $this->resolveJobSource($order);
        $approvedHpp = $order->latestApprovedHpp;
        $isWithoutWarranty = (int) ($order->garansi?->garansi_months ?? -1) === 0;
        $hppSnapshot = $approvedHpp
            ? $this->bastItemSnapshotService->fromApprovedHpp($approvedHpp, $isWithoutWarranty)
            : ['material_rows' => [], 'service_rows' => []];

        return [
            'nomor_order' => (string) $order->nomor_order,
            'notifikasi' => (string) ($order->notifikasi ?? ''),
            'deskripsi_pekerjaan' => (string) ($order->nama_pekerjaan ?? ''),
            'unit_kerja_peminta' => (string) ($order->seksi ?: $order->unit_kerja ?: ''),
            'unit_kerja' => (string) ($order->unit_kerja ?? ''),
            'seksi' => (string) ($order->seksi ?? ''),
            'purchase_order_number' => (string) ($order->purchaseOrder?->purchase_order_number ?? ''),
            'nilai_ece' => (string) ($approvedHpp?->total_keseluruhan ?? '0.00'),
            'hpp_id' => $approvedHpp?->id,
            'has_approved_hpp' => $approvedHpp !== null,
            'hpp_total' => (string) ($approvedHpp?->total_keseluruhan ?? '0.00'),
            'garansi_months' => $order->garansi?->garansi_months,
            'hpp_material_rows' => $hppSnapshot['material_rows'],
            'hpp_service_rows' => $hppSnapshot['service_rows'],
            'tanggal_mulai_pekerjaan' => $this->formatOptionalDate($this->resolveJobStartDate($jobSource)),
            'tanggal_selesai_pekerjaan' => $this->formatOptionalDate($this->resolveJobFinishDate($jobSource)),
        ];
    }

    /**
     * @return list<array<string, string>>
     */
    private function buildRowsFromHpp(?Hpp $hpp, string $type): array
    {
        if (! $hpp || ! is_array($hpp->item_groups)) {
            return [];
        }

        $snapshot = $this->bastItemSnapshotService->fromApprovedHpp($hpp, false);

        return $type === 'service' ? $snapshot['service_rows'] : $snapshot['material_rows'];
    }

    private function resolveJobStartDate(mixed $jobSource): mixed
    {
        if (! $jobSource) {
            return null;
        }

        if ($jobSource->tanggal_mulai_pekerjaan) {
            return $jobSource->tanggal_mulai_pekerjaan;
        }

        return (int) ($jobSource->progress_pekerjaan ?? 0) >= 11
            ? $jobSource->created_at
            : null;
    }

    private function resolveJobFinishDate(mixed $jobSource): mixed
    {
        if (! $jobSource) {
            return null;
        }

        if ($jobSource->tanggal_selesai_pekerjaan) {
            return $jobSource->tanggal_selesai_pekerjaan;
        }

        return (int) ($jobSource->progress_pekerjaan ?? 0) >= 100
            ? $jobSource->updated_at
            : null;
    }

    private function formatOptionalDate(mixed $date): string
    {
        if (! $date) {
            return '';
        }

        if (method_exists($date, 'format')) {
            return $date->format('Y-m-d');
        }

        return (string) $date;
    }

    /**
     * @param  array<string, string>  $meta
     */
    private function buildFormView(Request $request, ?LhppBast $lhpp, array $meta, string $terminType, ?LhppBast $parentLhpp = null): View
    {
        $lhpp?->loadMissing(['images', 'hpp', 'vendorSection', 'parentLhppBast.hpp', 'parentLhppBast.images', 'parentLhppBast.vendorSection']);
        $parentLhpp?->loadMissing(['images', 'hpp', 'vendorSection']);

        $sourceLhpp = $lhpp ?? $parentLhpp;
        $currentOrder = $sourceLhpp?->order ? $this->loadOrderWithRelations($sourceLhpp->order) : null;
        $orders = $currentOrder ? collect([$currentOrder]) : $this->eligibleOrders();

        $orderOptions = $orders
            ->filter()
            ->unique('id')
            ->map(fn (Order $order): array => $this->mapOrderOption($order))
            ->values();

        $selectedOrder = trim((string) old(
            'nomor_order',
            $currentOrder?->nomor_order
                ?? ($request->string('order')->toString() !== '' ? $request->string('order')->toString() : '')
        ));

        if ($selectedOrder === '' || ! $orderOptions->firstWhere('nomor_order', $selectedOrder)) {
            $selectedOrder = (string) ($orderOptions->first()['nomor_order'] ?? '');
        }
        $selectedOrderModel = $orders->firstWhere('nomor_order', $selectedOrder);

        $contractCatalog = $this->resolveContractCatalog();

        $tipePekerjaanOptions = LhppBast::tipePekerjaanOptions();
        $selectedTipePekerjaan = old('tipe_pekerjaan');

        if ($selectedTipePekerjaan === null) {
            if (filled($lhpp?->tipe_pekerjaan)) {
                $currentTipe = (string) $lhpp->tipe_pekerjaan;
                $currentSectionName = (string) ($lhpp->vendorSection?->name ?? '');

                if (($meta['isFormLocked'] ?? false) || array_key_exists($currentTipe, $tipePekerjaanOptions)) {
                    $selectedTipePekerjaan = $currentTipe;
                } elseif ($currentSectionName !== '' && array_key_exists($currentSectionName, $tipePekerjaanOptions)) {
                    $selectedTipePekerjaan = $currentSectionName;
                } else {
                    $selectedTipePekerjaan = '';
                }
            } elseif ($parentLhpp !== null) {
                $parentTipe = (string) ($parentLhpp->tipe_pekerjaan ?? '');
                $parentSectionName = (string) ($parentLhpp->vendorSection?->name ?? '');

                if ($parentTipe !== '' && array_key_exists($parentTipe, $tipePekerjaanOptions)) {
                    $selectedTipePekerjaan = $parentTipe;
                } elseif ($parentSectionName !== '' && array_key_exists($parentSectionName, $tipePekerjaanOptions)) {
                    $selectedTipePekerjaan = $parentSectionName;
                } else {
                    $selectedTipePekerjaan = '';
                }
            } else {
                $selectedTipePekerjaan = '';
            }
        }

        $approvalSignerPreview = app(ApprovalFlowSignerPreview::class)
            ->bastPreviewPayload($orders, $tipePekerjaanOptions, $lhpp);

        $isWithoutWarranty = $terminType === 'termin_1'
            && (int) ($selectedOrderModel?->garansi?->garansi_months ?? $lhpp?->garansi?->garansi_months ?? -1) === 0;
        $itemSource = $terminType === 'termin_2'
            ? ($parentLhpp?->item_source ?? LhppBast::ITEM_SOURCE_MANUAL)
            : $this->normalizeItemSource(old(
                'item_source',
                $lhpp?->item_source ?? LhppBast::ITEM_SOURCE_HPP_SNAPSHOT
            ));
        $itemSourceLocked = $terminType === 'termin_2'
            || ($lhpp !== null && ! $lhpp->canChangeItemSource());

        if ($terminType === 'termin_2' && $parentLhpp) {
            $calculation = $this->bastItemSnapshotService->fromParentBast($parentLhpp);
        } elseif ($itemSource === LhppBast::ITEM_SOURCE_HPP_SNAPSHOT) {
            $sourceHpp = $lhpp?->hpp ?: $selectedOrderModel?->latestApprovedHpp;
            $calculation = $sourceHpp
                ? $this->bastItemSnapshotService->fromApprovedHpp($sourceHpp, $isWithoutWarranty)
                : $this->calculateRows([], [], false, $isWithoutWarranty);
        } else {
            $emptyRow = [
                'contract_item_id' => null,
                'jenis_item' => '',
                'kategori_item' => '',
                'name' => '',
                'volume' => '',
                'unit' => '',
                'unit_price_raw' => '',
                'unit_price' => '',
                'amount' => '0.00',
                'amount_display' => '0',
            ];
            $materialRows = collect(old('material_rows', $lhpp?->material_items ?? [$emptyRow]))
                ->map(fn (array $row): array => $this->enrichLhppItemRow($row, $contractCatalog))
                ->values();
            $serviceRows = collect(old('service_rows', $lhpp?->service_items ?? [$emptyRow]))
                ->map(fn (array $row): array => $this->enrichLhppItemRow($row, $contractCatalog))
                ->values();

            try {
                $calculation = $this->calculateRows(
                    $materialRows->all(),
                    $serviceRows->all(),
                    false,
                    $isWithoutWarranty,
                );
            } catch (ValidationException) {
                $calculation = $this->calculateRows([], [], false, $isWithoutWarranty);
            }

            if ($calculation['material_rows'] === []) {
                $calculation['material_rows'] = $materialRows->all();
            }
            if ($calculation['service_rows'] === []) {
                $calculation['service_rows'] = $serviceRows->all();
            }
        }

        return view('dashboards.pkm', [
            'pageTitle' => $meta['pageTitle'],
            'pageDescription' => $meta['pageDescription'],
            'bastOrderOptions' => $orderOptions,
            'selectedBastOrder' => $selectedOrder,
            'selectedThreshold' => old('approval_threshold', $lhpp?->approval_threshold ?? $this->resolveThresholdFromTotals($terminType, $calculation['totals'], $isWithoutWarranty)),
            'selectedApprovalFlow' => array_values((array) old('approval_flow', $lhpp?->approval_flow ?? [])),
            'approvalFlowMatrix' => BastApprovalFlow::flowMatrix($terminType),
            'selectedTipePekerjaan' => $selectedTipePekerjaan,
            'tipePekerjaanOptions' => $tipePekerjaanOptions,
            'approvalSignerPreview' => $approvalSignerPreview,
            'bastDate' => old('tanggal_bast', optional($lhpp?->tanggal_bast)->format('Y-m-d') ?? now()->format('Y-m-d')),
            'tanggalMulaiPekerjaan' => old('tanggal_mulai_pekerjaan', optional($lhpp?->tanggal_mulai_pekerjaan)->format('Y-m-d') ?? optional($parentLhpp?->tanggal_mulai_pekerjaan)->format('Y-m-d')),
            'tanggalSelesaiPekerjaan' => old('tanggal_selesai_pekerjaan', optional($lhpp?->tanggal_selesai_pekerjaan)->format('Y-m-d') ?? optional($parentLhpp?->tanggal_selesai_pekerjaan)->format('Y-m-d')),
            'useFixedWorkDates' => (bool) ($lhpp || $parentLhpp),
            'existingImages' => $this->buildExistingImageList($lhpp, $parentLhpp, $isWithoutWarranty)->all(),
            'existingAttachment' => filled($lhpp?->attachment_pdf_path) ? [
                'name' => $lhpp->attachment_pdf_original_name ?: basename((string) $lhpp->attachment_pdf_path),
                'size' => $lhpp->attachment_pdf_size,
            ] : null,
            'initialMaterialRows' => $calculation['material_rows'],
            'initialServiceRows' => $calculation['service_rows'],
            'initialCalculation' => $calculation['totals'],
            'contractCatalog' => $contractCatalog,
            'formTitle' => $meta['formTitle'],
            'formAction' => $meta['formAction'],
            'formMethod' => $meta['formMethod'],
            'submitLabel' => $meta['submitLabel'],
            'terminType' => $terminType,
            'terminLabel' => $this->terminLabel($terminType),
            'documentNo' => $lhpp?->document_no ?: ($terminType === 'termin_2' ? $parentLhpp?->document_no : null),
            'isWithoutWarranty' => $isWithoutWarranty,
            'itemSource' => $itemSource,
            'itemSourceLocked' => $itemSourceLocked,
            'isFormLocked' => (bool) ($meta['isFormLocked'] ?? false),
        ]);
    }

    private function buildExistingImageList(
        ?LhppBast $lhpp,
        ?LhppBast $parentLhpp = null,
        bool $isWithoutWarranty = false
    ): Collection {
        $parentImages = collect($parentLhpp?->images ?? [])
            ->map(fn (LhppBastImage $image): array => [
                'name' => $image->file_name ?: basename((string) $image->file_path),
                'url' => $image->file_path ? Storage::disk('public')->url($image->file_path) : null,
                'source' => $isWithoutWarranty ? 'BAST/LHPP' : 'Termin 1',
            ]);

        $ownImages = collect($lhpp?->images ?? [])
            ->map(fn (LhppBastImage $image): array => [
                'name' => $image->file_name ?: basename((string) $image->file_path),
                'url' => $image->file_path ? Storage::disk('public')->url($image->file_path) : null,
                'source' => ($lhpp?->termin_type === 'termin_2')
                    ? 'Tambahan Termin 2'
                    : ($isWithoutWarranty ? 'BAST/LHPP' : 'Termin 1'),
            ]);

        return $parentImages
            ->concat($ownImages)
            ->unique(fn (array $image): string => (string) ($image['url'] ?? $image['name']))
            ->values();
    }

    private function shouldStartBastApproval(LhppBast $lhpp): bool
    {
        return $lhpp->termin_type === 'termin_2'
            || $lhpp->quality_control_status === 'approved';
    }

    private function assignBastDocumentNumber(LhppBast $lhpp, ?LhppBast $parentLhpp, mixed $date): void
    {
        if (filled($lhpp->document_no)) {
            return;
        }

        if ($lhpp->termin_type === 'termin_2') {
            abort_if(! $parentLhpp, Response::HTTP_BAD_REQUEST, 'BAST Termin 1 tidak ditemukan.');

            $parentLhpp = LhppBast::query()
                ->whereKey($parentLhpp->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->documentNumberGenerator->copyFromTerminOne($lhpp, $parentLhpp);
            $lhpp->save();

            return;
        }

        $this->documentNumberGenerator->assignToTerminOne($lhpp, $date);
        $lhpp->save();
    }

    private function syncBastSignaturesBeforeApprovalStarts(LhppBast $lhpp): void
    {
        $lhpp->refresh();

        if ($lhpp->hasApprovalStarted()) {
            return;
        }

        $flow = is_array($lhpp->approval_flow)
            ? array_values(array_filter(
                array_map(static fn (mixed $role): string => trim((string) $role), $lhpp->approval_flow),
                static fn (string $role): bool => $role !== ''
            ))
            : [];

        if ($flow === []) {
            return;
        }

        $lockedSignatures = $lhpp->signatures()
            ->where('status', LhppBastSignature::STATUS_LOCKED)
            ->orderBy('step_order')
            ->get();
        $lockedFlow = $lockedSignatures->pluck('role_label')->map(static fn (mixed $role): string => trim((string) $role))->filter()->values()->all();
        if ($lockedFlow === []) {
            return;
        }
        $effectiveSteps = $this->effectiveFlowResolver->resolveSteps($lhpp, $flow);
        $effectiveFlow = collect($effectiveSteps)->pluck('flow_role_label')->values()->all();

        if ($effectiveFlow !== $flow) {
            return;
        }

        $expected = collect($effectiveSteps)
            ->map(fn (array $step, int $index): array => [
                'step_order' => $index + 1,
                'role_key' => $step['role_key'],
                'signer_user_id' => $step['user']->id,
            ]);
        $signerMatches = $lockedSignatures->count() === $expected->count()
            && $lockedSignatures->values()->every(function (LhppBastSignature $signature, int $index) use ($expected): bool {
                $item = $expected[$index];

                return $signature->step_order === $item['step_order']
                    && $signature->role_key === $item['role_key']
                    && (int) $signature->signer_user_id === (int) $item['signer_user_id'];
            });

        if ($lockedFlow === $flow && $signerMatches) {
            return;
        }

        $lhpp->signatures()
            ->where('status', LhppBastSignature::STATUS_LOCKED)
            ->delete();

        $lhpp->unsetRelation('signatures');
        $this->signatureBuilder->ensureSignatures($lhpp->fresh());
    }

    /**
     * @param  array<string, string>  $totals
     */
    private function resolveThresholdFromTotals(string $terminType, array $totals, bool $isWithoutWarranty = false): string
    {
        $amount = $terminType === 'termin_2'
            ? (float) ($totals['termin_2_nilai'] ?? 0)
            : (float) ($totals['termin_1_nilai'] ?? 0);

        return $amount > 250000000 ? 'over_250' : 'under_250';
    }

    /**
     * @param  array<string, mixed>  $totals
     * @return array{approval_threshold: string, approval_case: ?string, approval_flow: list<string>}
     */
    private function resolveApprovalPayload(
        string $terminType,
        array $totals,
        mixed $submittedFlow,
        bool $isWithoutWarranty,
        LhppBast $approvalContext
    ): array {
        $threshold = $this->resolveThresholdFromTotals($terminType, $totals, $isWithoutWarranty);
        $this->ensureTerminTwoExcludesRequesterManager($terminType, $submittedFlow);
        $baseFlow = BastApprovalFlow::resolveApprovalFlow($threshold, $terminType);

        try {
            $defaultFlow = $this->effectiveFlowResolver->effectiveFlowLabels($approvalContext, $baseFlow);
            $effectiveSubmittedFlow = is_array($submittedFlow) && $submittedFlow !== []
                ? $this->effectiveFlowResolver->effectiveFlowLabels($approvalContext, array_values($submittedFlow))
                : $submittedFlow;
        } catch (ValidationException) {
            // Preserve the existing draft/QC workflow when approver structure is not complete yet.
            // The signature builder still performs strict resolution before approval is activated.
            $defaultFlow = $baseFlow;
            $effectiveSubmittedFlow = $submittedFlow;
        }
        $flow = $this->resolveApprovalFlowSnapshot($defaultFlow, $effectiveSubmittedFlow);

        return [
            'approval_threshold' => $threshold,
            'approval_case' => BastApprovalFlow::resolveApprovalCase($terminType, $threshold),
            'approval_flow' => $flow,
        ];
    }

    private function makeApprovalContext(
        Order $order,
        Hpp $hpp,
        string $terminType,
        string $tipePekerjaan
    ): LhppBast {
        $context = new LhppBast([
            'termin_type' => $terminType,
            'tipe_pekerjaan' => $tipePekerjaan,
            'vendor_work_type_section_id' => $this->resolveVendorSectionId($tipePekerjaan),
        ]);
        $context->setRelation('order', $order);
        $context->setRelation('hpp', $hpp);

        return $context;
    }

    private function ensureTerminTwoExcludesRequesterManager(string $terminType, mixed $submittedFlow): void
    {
        if ($this->normalizeTerminType($terminType) !== 'termin_2' || ! is_array($submittedFlow)) {
            return;
        }

        $containsRequesterManager = collect($submittedFlow)->contains(function (mixed $role): bool {
            $normalizedRole = Str::lower(trim((string) $role));

            return in_array($normalizedRole, [
                'manager peminta',
                'manager user',
                'manager_peminta',
            ], true);
        });

        if ($containsRequesterManager) {
            throw ValidationException::withMessages([
                'approval_flow' => 'Manager Peminta tidak termasuk approval BAST Termin 2.',
            ]);
        }
    }

    /**
     * @param  list<string>  $defaultFlow
     * @return list<string>
     */
    private function resolveApprovalFlowSnapshot(array $defaultFlow, mixed $submittedFlow): array
    {
        if ($defaultFlow === []) {
            throw ValidationException::withMessages([
                'approval_flow' => 'Default approval flow BAST tidak ditemukan untuk threshold nilai yang dipilih.',
            ]);
        }

        $submittedFlow = is_array($submittedFlow)
            ? collect($submittedFlow)
                ->map(fn (mixed $role): string => trim((string) $role))
                ->filter()
                ->values()
                ->all()
            : [];

        if ($submittedFlow === []) {
            $this->ensureControllerApprovalOrderForBast($defaultFlow);

            return array_values($defaultFlow);
        }

        if (! $this->hasSameApprovalRoles($defaultFlow, $submittedFlow)) {
            throw ValidationException::withMessages([
                'approval_flow' => 'Snapshot approval flow BAST hanya boleh diubah urutannya. Role approval tidak boleh ditambah, dihapus, atau diganti.',
            ]);
        }

        $this->ensureDiropsIsLastForBast($submittedFlow);
        $this->ensureControllerApprovalOrderForBast($submittedFlow);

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

    /**
     * @param  list<string>  $flow
     */
    private function ensureDiropsIsLastForBast(array $flow): void
    {
        $diropsIndex = array_search('DIROPS', $flow, true);

        if ($diropsIndex !== false && $diropsIndex !== array_key_last($flow)) {
            throw ValidationException::withMessages([
                'approval_flow' => 'DIROPS harus tetap menjadi step terakhir karena tahap ini memakai upload dokumen final.',
            ]);
        }
    }

    /**
     * @param  list<string>  $flow
     */
    private function ensureControllerApprovalOrderForBast(array $flow): void
    {
        $managerIndex = array_search('Manager Pengendali', $flow, true);
        $smIndex = array_search('SM Pengendali', $flow, true);
        $gmIndex = array_search('GM Pengendali', $flow, true);

        if (
            $managerIndex === false
            || $smIndex === false
            || $gmIndex === false
            || ! ($managerIndex < $smIndex && $smIndex < $gmIndex)
        ) {
            throw ValidationException::withMessages([
                'approval_flow' => 'Urutan Pengendali wajib Manager Pengendali, SM Pengendali, lalu GM Pengendali.',
            ]);
        }
    }

    private function normalizeTerminType(string $termin): string
    {
        return match ($termin) {
            'termin_2', 'termin-2', '2' => 'termin_2',
            default => 'termin_1',
        };
    }

    private function terminSlug(string $terminType): string
    {
        return $terminType === 'termin_2' ? 'termin-2' : 'termin-1';
    }

    private function terminLabel(string $terminType): string
    {
        return $terminType === 'termin_2' ? 'Termin 2' : 'Termin 1';
    }

    private function resolveVendorSectionId(string $sectionName): ?int
    {
        return VendorWorkTypeSection::query()
            ->whereHas('vendorWorkType', fn ($query) => $query->where('name', VendorWorkType::FIXED_VENDOR_NAME))
            ->where('normalized_name', Str::lower(trim($sectionName)))
            ->value('id');
    }

    private function storeUploadedImages(StoreLhppBastRequest $request, LhppBast $lhpp): void
    {
        $files = $request->file('gambar', []);

        if (! is_array($files) || $files === []) {
            return;
        }

        foreach ($files as $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }

            $stored = \App\Support\DocumentationImageStorage::store(
                $file,
                sprintf('lhpp-basts/%s/%s', $lhpp->nomor_order, $lhpp->termin_type),
                'public',
            );

            $lhpp->images()->create([
                'file_path' => $stored['path'],
                'file_name' => $file->getClientOriginalName(),
                'mime_type' => $stored['mime_type'],
                'file_size' => $stored['size'],
                'created_by' => $request->user()?->id,
            ]);
        }
    }

    private function stageUploadedImages(StoreLhppBastRequest $request, string $nomorOrder, string $terminType): array
    {
        $staged = [];
        try {
            foreach ((array) $request->file('gambar', []) as $file) {
                if (! $file?->isValid()) {
                    continue;
                }
                $stored = \App\Support\DocumentationImageStorage::store(
                    $file,
                    "lhpp-basts/{$nomorOrder}/{$terminType}",
                    'public',
                );
                $staged[] = [
                    'file_path' => $stored['path'],
                    'file_name' => $file->getClientOriginalName(),
                    'mime_type' => $stored['mime_type'],
                    'file_size' => $stored['size'],
                ];
            }

            return $staged;
        } catch (Throwable $exception) {
            Storage::disk('public')->delete(collect($staged)->pluck('file_path')->all());
            throw $exception;
        }
    }

    /**
     * @return array<string, int|string>|null
     */
    private function stageUploadedAttachment(
        StoreLhppBastRequest $request,
        string $nomorOrder,
        string $terminType
    ): ?array {
        $file = $request->file('attachment_pdf');

        if (! $file) {
            return null;
        }

        try {
            $this->bastPdfAttachmentService->assertReadable($file);
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'attachment_pdf' => 'Lampiran BAST harus berupa PDF yang dapat dibuka dan digabungkan.',
            ]);
        }

        $path = $file->storeAs(
            "lhpp-basts/{$nomorOrder}/{$terminType}/attachments",
            'lampiran-bast-'.now()->format('YmdHis').'-'.Str::uuid().'.pdf',
            'public'
        );

        return [
            'attachment_pdf_path' => $path,
            'attachment_pdf_original_name' => $file->getClientOriginalName(),
            'attachment_pdf_mime_type' => $file->getClientMimeType(),
            'attachment_pdf_size' => $file->getSize(),
        ];
    }

    /**
     * @param  array<string, int|string>|null  $stagedAttachment
     * @return array<string, int|string>
     */
    private function attachmentAttributes(?array $stagedAttachment): array
    {
        return $stagedAttachment ?? [];
    }

    private function deleteStoredAttachment(?string $path): void
    {
        if (blank($path)) {
            return;
        }

        try {
            Storage::disk('public')->delete(ltrim($path, '/'));
        } catch (Throwable $exception) {
            Log::warning('Failed to clean up BAST PDF attachment.', [
                'path' => $path,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $materialRows
     * @param  array<int, array<string, mixed>>  $serviceRows
     * @return array<string, mixed>
     */
    private function calculateRows(
        array $materialRows,
        array $serviceRows,
        bool $preserveEmptyRows = false,
        bool $isWithoutWarranty = false
    ): array {
        $normalizedMaterialRows = $this->normalizeItemRows($materialRows, $preserveEmptyRows, 'material');
        $normalizedServiceRows = $this->normalizeItemRows($serviceRows, $preserveEmptyRows, 'service');

        $subtotalMaterial = $this->sumAmounts($normalizedMaterialRows);
        $subtotalJasa = $this->sumAmounts($normalizedServiceRows);
        $totalAktualBiaya = $this->addCurrencyDecimals($subtotalMaterial, $subtotalJasa);

        if ($isWithoutWarranty) {
            $termin1Nilai = $totalAktualBiaya;
            $termin2Nilai = '0.00';
        } else {
            $termin1Nilai = $this->multiplyCurrencyDecimal($totalAktualBiaya, '0.95');
            $termin2Nilai = $this->subtractCurrencyDecimals($totalAktualBiaya, $termin1Nilai);
        }

        return [
            'material_rows' => $normalizedMaterialRows,
            'service_rows' => $normalizedServiceRows,
            'totals' => [
                'subtotal_material' => $subtotalMaterial,
                'subtotal_jasa' => $subtotalJasa,
                'total_aktual_biaya' => $totalAktualBiaya,
                'termin_1_nilai' => $termin1Nilai,
                'termin_2_nilai' => $termin2Nilai,
                'subtotal_material_display' => $this->displayCurrency($subtotalMaterial),
                'subtotal_jasa_display' => $this->displayCurrency($subtotalJasa),
                'total_aktual_biaya_display' => $this->displayCurrency($totalAktualBiaya),
                'termin_1_nilai_display' => $this->displayCurrency($termin1Nilai),
                'termin_2_nilai_display' => $this->displayCurrency($termin2Nilai),
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, string>>
     */
    private function normalizeItemRows(array $rows, bool $preserveEmptyRows = false, string $group = 'service'): array
    {
        $normalizedRows = [];

        foreach ($rows as $row) {
            $contractItem = null;
            if (filled($row['contract_item_id'] ?? null)) {
                $contractItem = FabricationConstructionContract::query()->find($row['contract_item_id']);
            }

            $jenisItem = trim((string) ($contractItem?->jenis_item ?? $row['jenis_item'] ?? ''));
            $kategoriItem = trim((string) ($contractItem?->kategori_item ?? $row['kategori_item'] ?? ''));
            $name = trim((string) ($contractItem?->nama_item ?? $row['name'] ?? ''));
            $volume = $this->normalizeNumericString($row['volume'] ?? '');
            $unit = trim((string) ($contractItem?->satuan ?? $row['unit'] ?? 'Jam'));
            $unitPrice = $this->normalizeCurrencyDecimal($contractItem?->harga_satuan ?? '');

            if ($name !== '' && ! $contractItem) {
                throw ValidationException::withMessages(['items' => "Item {$name} tidak ditemukan pada katalog kontrak. Pilih ulang item."]);
            }
            if ($contractItem) {
                $isMaterial = str_contains(Str::upper($jenisItem), 'MATERIAL');
                if (($group === 'material') !== $isMaterial) {
                    throw ValidationException::withMessages(['items' => "Item {$name} tidak sesuai kelompok {$group}."]);
                }
                if (! $preserveEmptyRows && (float) $volume <= 0) {
                    throw ValidationException::withMessages(['items' => "Volume item {$name} wajib lebih besar dari nol."]);
                }
            }
            $amount = $this->multiplyCurrencyDecimal($volume, $unitPrice);

            if ($name === '' && $this->isZeroNumericString($volume) && $this->isZeroCurrency($unitPrice)) {
                if (! $preserveEmptyRows) {
                    continue;
                }

                $normalizedRows[] = [
                    'contract_item_id' => '',
                    'jenis_item' => $jenisItem,
                    'kategori_item' => $kategoriItem,
                    'name' => '',
                    'volume' => '',
                    'unit' => $unit !== 'Jam' ? $unit : '',
                    'unit_price_raw' => '',
                    'unit_price' => '',
                    'amount' => '0.00',
                    'amount_display' => '0',
                ];

                continue;
            }

            $normalizedRows[] = [
                'jenis_item' => $jenisItem,
                'kategori_item' => $kategoriItem,
                'contract_item_id' => $contractItem?->id,
                'name' => $name,
                'volume' => $volume === '0' ? '' : $volume,
                'unit' => $unit !== '' ? $unit : 'Jam',
                'unit_price_raw' => $unitPrice,
                'unit_price' => $this->displayEditableCurrency($unitPrice),
                'amount' => $amount,
                'amount_display' => $this->displayCurrency($amount),
            ];
        }

        return $normalizedRows;
    }

    /**
     * @return list<array<string, string>>
     */
    private function resolveContractCatalog(): array
    {
        return FabricationConstructionContract::query()
            ->whereNotNull('nama_item')
            ->whereRaw("TRIM(nama_item) <> ''")
            ->orderBy('jenis_item')
            ->orderBy('kategori_item')
            ->orderBy('nama_item')
            ->get()
            ->map(fn (FabricationConstructionContract $item): array => [
                'id' => (string) $item->id,
                'jenis_item' => trim((string) $item->jenis_item),
                'kategori_item' => trim((string) ($item->kategori_item ?? '')),
                'nama_item' => trim((string) $item->nama_item),
                'satuan' => trim((string) $item->satuan),
                'harga_satuan' => $this->displayEditableCurrency((string) $item->harga_satuan),
                'harga_satuan_raw' => $this->normalizeCurrencyDecimal($item->harga_satuan),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array<string, string>>  $contractCatalog
     * @return array<string, mixed>
     */
    private function enrichLhppItemRow(array $row, array $contractCatalog): array
    {
        $enriched = [
            'contract_item_id' => $row['contract_item_id'] ?? null,
            'jenis_item' => trim((string) ($row['jenis_item'] ?? '')),
            'sub_jenis_item' => trim((string) ($row['sub_jenis_item'] ?? '')),
            'kategori_item' => trim((string) ($row['kategori_item'] ?? '')),
            'name' => trim((string) ($row['name'] ?? '')),
            'jumlah_item' => trim((string) ($row['jumlah_item'] ?? '')),
            'volume' => $row['volume'] ?? '',
            'unit' => trim((string) ($row['unit'] ?? '')),
            'unit_price' => $row['unit_price'] ?? '',
            'unit_price_raw' => $row['unit_price_raw'] ?? $row['unit_price'] ?? '',
            'amount' => $row['amount'] ?? '0.00',
            'amount_display' => $row['amount_display'] ?? '0',
            'keterangan' => trim((string) ($row['keterangan'] ?? '')),
        ];

        if ($enriched['name'] === '') {
            return $enriched;
        }

        $matchedItem = collect($contractCatalog)
            ->first(function (array $item) use ($enriched): bool {
                if (($item['nama_item'] ?? '') !== $enriched['name']) {
                    return false;
                }

                if ($enriched['jenis_item'] !== '' && ($item['jenis_item'] ?? '') !== $enriched['jenis_item']) {
                    return false;
                }

                if ($enriched['kategori_item'] !== '' && ($item['kategori_item'] ?? '') !== $enriched['kategori_item']) {
                    return false;
                }

                return true;
            });

        if (! $matchedItem) {
            $matchedItem = collect($contractCatalog)
                ->first(fn (array $item): bool => ($item['nama_item'] ?? '') === $enriched['name']);
        }

        if ($matchedItem) {
            $enriched['contract_item_id'] = $matchedItem['id'] ?? null;
        }

        if (! $matchedItem) {
            return $enriched;
        }

        $enriched['jenis_item'] = $enriched['jenis_item'] !== '' ? $enriched['jenis_item'] : (string) ($matchedItem['jenis_item'] ?? '');
        $enriched['kategori_item'] = $enriched['kategori_item'] !== '' ? $enriched['kategori_item'] : (string) ($matchedItem['kategori_item'] ?? '');
        $enriched['unit'] = $enriched['unit'] !== '' ? $enriched['unit'] : (string) ($matchedItem['satuan'] ?? '');
        $enriched['unit_price'] = $enriched['unit_price'] !== '' ? $enriched['unit_price'] : (string) ($matchedItem['harga_satuan'] ?? '');
        $enriched['unit_price_raw'] = $enriched['unit_price_raw'] !== '' ? $enriched['unit_price_raw'] : (string) ($matchedItem['harga_satuan_raw'] ?? '');

        return $enriched;
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     */
    private function sumAmounts(array $rows): string
    {
        $total = '0.00';

        foreach ($rows as $row) {
            $total = $this->addCurrencyDecimals($total, $row['amount'] ?? '0.00');
        }

        return $total;
    }

    private function normalizeNumericString(mixed $value): string
    {
        $normalized = preg_replace('/[^0-9,.\-]/', '', trim((string) $value)) ?? '';

        if ($normalized === '' || $normalized === '-' || $normalized === '.' || $normalized === ',') {
            return '0';
        }

        $isNegative = str_starts_with($normalized, '-');
        $unsigned = ltrim($normalized, '-');

        if (str_contains($unsigned, ',') && str_contains($unsigned, '.')) {
            $lastComma = strrpos($unsigned, ',');
            $lastDot = strrpos($unsigned, '.');

            if ($lastComma !== false && $lastDot !== false && $lastComma > $lastDot) {
                $unsigned = str_replace('.', '', $unsigned);
                $unsigned = str_replace(',', '.', $unsigned);
            } else {
                $unsigned = str_replace(',', '', $unsigned);
            }
        } elseif (str_contains($unsigned, ',')) {
            $unsigned = str_replace(',', '.', $unsigned);
        } elseif (substr_count($unsigned, '.') > 1) {
            $unsigned = str_replace('.', '', $unsigned);
        }

        if (str_contains($unsigned, '.')) {
            [$integer, $decimal] = array_pad(explode('.', $unsigned, 2), 2, '');
            $integer = ltrim($integer, '0');
            $decimal = rtrim($decimal, '0');

            $normalizedNumber = ($integer === '' ? '0' : $integer).($decimal !== '' ? ".{$decimal}" : '');

            return $isNegative ? "-{$normalizedNumber}" : $normalizedNumber;
        }

        $integer = ltrim($unsigned, '0');
        $normalizedNumber = $integer === '' ? '0' : $integer;

        return $isNegative ? "-{$normalizedNumber}" : $normalizedNumber;
    }

    private function normalizeCurrencyDecimal(mixed $value): string
    {
        $normalized = $this->normalizeNumericString($value);

        if (! str_contains($normalized, '.')) {
            return $normalized.'.00';
        }

        [$integer, $decimal] = array_pad(explode('.', $normalized, 2), 2, '');
        $decimal = substr(str_pad($decimal, 2, '0'), 0, 2);

        return "{$integer}.{$decimal}";
    }

    private function multiplyCurrencyDecimal(string $left, string $right): string
    {
        return number_format(
            (float) $this->normalizeNumericString($left) * (float) $this->normalizeCurrencyDecimal($right),
            2,
            '.',
            ''
        );
    }

    private function addCurrencyDecimals(string $left, string $right): string
    {
        return number_format(
            (float) $this->normalizeCurrencyDecimal($left) + (float) $this->normalizeCurrencyDecimal($right),
            2,
            '.',
            ''
        );
    }

    private function subtractCurrencyDecimals(string $left, string $right): string
    {
        return number_format(
            (float) $this->normalizeCurrencyDecimal($left) - (float) $this->normalizeCurrencyDecimal($right),
            2,
            '.',
            ''
        );
    }

    private function normalizeItemSource(mixed $value): string
    {
        return $value === LhppBast::ITEM_SOURCE_HPP_SNAPSHOT
            ? LhppBast::ITEM_SOURCE_HPP_SNAPSHOT
            : LhppBast::ITEM_SOURCE_MANUAL;
    }

    private function isZeroNumericString(string $value): bool
    {
        return (float) $this->normalizeNumericString($value) === 0.0;
    }

    private function isZeroCurrency(string $value): bool
    {
        return (float) $this->normalizeCurrencyDecimal($value) === 0.0;
    }

    private function displayCurrency(string $value): string
    {
        return number_format((float) $this->normalizeCurrencyDecimal($value), 0, ',', '.');
    }

    private function displayEditableCurrency(string $value): string
    {
        return number_format((float) $this->normalizeCurrencyDecimal($value), 0, ',', '.');
    }

    private function rethrowExpectedException(Throwable $exception): void
    {
        if ($exception instanceof ValidationException
            || $exception instanceof HttpExceptionInterface
            || $exception instanceof AuthorizationException) {
            throw $exception;
        }
    }
}
