<?php

namespace App\Http\Controllers\Pkm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pkm\StoreLhppBastRequest;
use App\Models\Garansi;
use App\Models\Hpp;
use App\Models\LhppBast;
use App\Models\LhppBastSignature;
use App\Models\Order;
use App\Models\VendorWorkType;
use App\Models\VendorWorkTypeSection;
use App\Services\Approvals\ApprovalNotificationService;
use App\Services\Approvals\BulkApprovalNotificationService;
use App\Services\Approvals\PkmBulkResendCooldownService;
use App\Services\Pkm\BastCalculationService;
use App\Services\Pkm\BastDeletionService;
use App\Services\Pkm\BastFormViewModel;
use App\Services\Pkm\BastItemSnapshotService;
use App\Services\Pkm\BastPdfAttachmentService;
use App\Services\Pkm\BastPdfBundleService;
use App\Support\BastApprovalFlow;
use App\Support\BastApprovalSignatureBuilder;
use App\Support\BastDisplayLabel;
use App\Support\BastDocumentNumberGenerator;
use App\Support\BastEffectiveApprovalFlowResolver;
use App\Support\BastIndexTabs;
use App\Support\PrivateDocumentStorage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
        private readonly BastCalculationService $calculationService,
        private readonly BastPdfBundleService $pdfBundleService,
        private readonly BastFormViewModel $formViewModel,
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

            $pendingTerminOneOrders = $this->formViewModel->eligibleOrders()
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
            return $this->formViewModel->buildFormView($request, null, [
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

            return $this->formViewModel->buildFormView($request, null, [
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

            return $this->formViewModel->buildFormView($request, $lhpp, [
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

        $calculation = $this->calculationService->calculateRows(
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
                : $this->calculationService->normalizeItemSource($request->input('item_source'));
            if ($terminType === 'termin_2' && $parentLhpp) {
                $calculation = $this->bastItemSnapshotService->fromParentBast($parentLhpp);
            } elseif ($itemSource === LhppBast::ITEM_SOURCE_HPP_SNAPSHOT) {
                $calculation = $this->bastItemSnapshotService->fromApprovedHpp($approvedHpp, $isWithoutWarranty);
            } else {
                $calculation = $this->calculationService->calculateRows(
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
            }

            Gate::authorize('update', $lhpp);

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
            $requestedItemSource = $this->calculationService->normalizeItemSource(
                $request->validated('item_source') ?? $lhpp->item_source ?? LhppBast::ITEM_SOURCE_MANUAL
            );
            $itemSource = $terminType === 'termin_2'
                ? ($parentLhpp?->item_source ?? LhppBast::ITEM_SOURCE_MANUAL)
                : $requestedItemSource;

            if ($terminType === 'termin_1' && $itemSource !== $lhpp->item_source) {
                Gate::authorize('changeItemSource', $lhpp);
            }

            if ($terminType === 'termin_2' && $parentLhpp) {
                $calculation = $this->bastItemSnapshotService->fromParentBast($parentLhpp);
            } elseif ($itemSource === LhppBast::ITEM_SOURCE_HPP_SNAPSHOT) {
                $calculation = $this->bastItemSnapshotService->fromApprovedHpp($approvedHpp, $isWithoutWarranty);
            } else {
                $calculation = $this->calculationService->calculateRows(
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

            if (Gate::denies('delete', $lhpp)) {
                Log::warning('Blocked deletion of signed BAST/LHPP document.', [
                    'status_code' => Response::HTTP_FORBIDDEN,
                    'user_id' => $request->user()?->id,
                    'lhpp_bast_id' => $lhpp->id,
                    'nomor_order' => $lhpp->nomor_order,
                    'termin_type' => $lhpp->termin_type,
                ]);

                Gate::authorize('delete', $lhpp);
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
            $this->rethrowExpectedException($exception);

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

            return $this->pdfBundleService->renderResponse($request, $lhpp, $terminType);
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
        $absolutePath = PrivateDocumentStorage::path($signature->signed_document_path);
        abort_unless($absolutePath !== null, Response::HTTP_NOT_FOUND);

        return response()->file(
            $absolutePath,
            [
                'Content-Type' => $signature->signed_document_mime_type ?: (PrivateDocumentStorage::mimeType($signature->signed_document_path) ?: 'application/octet-stream'),
                'Content-Disposition' => 'inline; filename="'.$this->safeFilename(
                    $signature->signed_document_original_name ?: basename($signature->signed_document_path)
                ).'"',
            ],
        );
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

            return [$this->formViewModel->loadOrderWithRelations($parentLhpp->order), $parentLhpp];
        }

        return [$this->formViewModel->resolveEligibleOrder($nomorOrder), null];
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

            return [$this->formViewModel->loadOrderWithRelations($parentLhpp->order), $parentLhpp];
        }

        return [$this->formViewModel->loadOrderWithRelations($lhpp->order), null];
    }

    private function resolveLhppByOrderAndTermin(string $nomorOrder, string $terminType): ?LhppBast
    {
        return LhppBast::query()
            ->with(['order', 'hpp', 'parentLhppBast.hpp', 'parentLhppBast.images', 'terminTwo', 'images', 'garansi', 'signatures'])
            ->where('nomor_order', $nomorOrder)
            ->where('termin_type', $terminType)
            ->first();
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

        $jobSource = $this->formViewModel->resolveJobSource($order);

        return [
            $fallbackStartDate ?: $this->formViewModel->resolveJobStartDate($jobSource),
            $fallbackFinishDate ?: $this->formViewModel->resolveJobFinishDate($jobSource),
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
        $threshold = $this->calculationService->resolveThresholdFromTotals($terminType, $totals, $isWithoutWarranty);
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

        $path = PrivateDocumentStorage::storeUploadedFile(
            $file,
            "lhpp-basts/{$nomorOrder}/{$terminType}/attachments",
            'lampiran-bast-'.now()->format('YmdHis').'-'.Str::uuid().'.pdf',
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
            PrivateDocumentStorage::delete($path);
        } catch (Throwable $exception) {
            Log::warning('Failed to clean up BAST PDF attachment.', [
                'path' => $path,
                'error' => $exception->getMessage(),
            ]);
        }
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
