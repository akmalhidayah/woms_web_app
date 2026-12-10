<?php

namespace App\Http\Controllers\User;

use App\Domain\Orders\Enums\OrderUserNoteStatus;
use App\Http\Controllers\Admin\WorkshopHandoverController as AdminWorkshopHandoverController;
use App\Http\Controllers\Controller;
use App\Models\BengkelPic;
use App\Models\BengkelTask;
use App\Models\Hpp;
use App\Models\HppSignature;
use App\Models\InitialWork;
use App\Models\InitialWorkSignature;
use App\Models\LhppBast;
use App\Models\LhppBastSignature;
use App\Models\Order;
use App\Models\OrderDocument;
use App\Models\OrderWorkshop;
use App\Models\QualityControlReport;
use App\Models\QualityControlSignature;
use App\Models\WorkshopHandover;
use App\Models\WorkshopWorkPackage;
use App\Services\Orders\OrderDocumentService;
use App\Services\Pkm\BastPdfAttachmentService;
use App\Support\ApprovalWhatsappLink;
use App\Support\BastDisplayLabel;
use App\Support\PdfMergeService;
use App\Support\ScopeOfWorkPdfPresenter;
use App\Support\SignatureImageStorage;
use App\Support\WorkshopReadiness;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class OrderTrackingController extends Controller
{
    public function __construct(
        private readonly OrderDocumentService $orderDocumentService,
        private readonly BastPdfAttachmentService $bastPdfAttachmentService,
    ) {}

    public function index(Request $request): View
    {
        $orderType = $request->string('order_type')->toString();
        $orderType = in_array($orderType, ['workshop', 'service'], true) ? $orderType : 'all';
        $currentYear = (int) now()->year;
        $year = (int) $request->integer('year', $currentYear);

        $filters = [
            'notification_number' => trim((string) $request->string('notification_number')),
            'order_type' => $orderType,
            'year' => $year > 0 ? $year : $currentYear,
            'unit_work' => trim((string) $request->string('unit_work')),
            'sortOrder' => $request->string('sortOrder')->toString() === 'oldest' ? 'oldest' : 'latest',
            'entries' => max(10, min(100, (int) $request->integer('entries', 10))),
        ];

        $filteredQuery = $this->applyDashboardFilters($this->baseQuery(), $filters);

        $orders = (clone $filteredQuery)
            ->when(
                $filters['sortOrder'] === 'oldest',
                fn (Builder $query) => $query->orderBy('tanggal_order')->orderBy('id'),
                fn (Builder $query) => $query->orderByDesc('tanggal_order')->orderByDesc('id')
            )
            ->paginate($filters['entries'])
            ->withQueryString();

        $cards = $orders->getCollection()
            ->map(fn (Order $order) => $this->mapOrderForCard($order))
            ->values();

        $orders->setCollection($cards);

        $allOrders = (clone $filteredQuery)->get();

        $workshopOrders = $allOrders->filter(
            fn (Order $order) => in_array($order->catatan_status, [
                OrderUserNoteStatus::ApprovedWorkshop,
                OrderUserNoteStatus::ApprovedWorkshopJasa,
            ], true)
        )->count();

        $serviceOrders = $allOrders->filter(
            fn (Order $order) => $order->catatan_status === OrderUserNoteStatus::ApprovedJasa
        )->count();

        $completedWorkshopOrders = $allOrders->filter(
            fn (Order $order) => in_array($order->catatan_status, [
                OrderUserNoteStatus::ApprovedWorkshop,
                OrderUserNoteStatus::ApprovedWorkshopJasa,
            ], true)
                && $order->orderWorkshop?->progress_status === OrderWorkshop::PROGRESS_DONE
        )->count();

        $completedServiceOrders = $allOrders->filter(
            fn (Order $order) => $order->catatan_status === OrderUserNoteStatus::ApprovedJasa
                && (int) ($this->resolveProgress($order)['percent'] ?? 0) >= 100
        )->count();

        return view('user.orders.index', [
            'orders' => $orders,
            'filters' => $filters,
            'yearOptions' => $this->dashboardYearOptions($currentYear),
            'stats' => [
                'total_orders' => $allOrders->count(),
                'workshop_orders' => $workshopOrders,
                'service_orders' => $serviceOrders,
                'completed_orders' => $completedWorkshopOrders + $completedServiceOrders,
                'completed_workshop_orders' => $completedWorkshopOrders,
                'completed_service_orders' => $completedServiceOrders,
                'emergency_orders' => $allOrders->filter(
                    fn (Order $order) => Order::priorityPrimaryFor($order->prioritas) === 'emergency'
                )->count(),
                'po_ready' => $allOrders->filter(
                    fn (Order $order) => filled($order->purchaseOrder?->purchase_order_number)
                )->count(),
                'bast_ready' => $allOrders->filter(
                    fn (Order $order) => $order->lhppBasts->where('termin_type', 'termin_1')->isNotEmpty()
                )->count(),
            ],
            'units' => Order::query()
                ->whereNotNull('unit_kerja')
                ->where('unit_kerja', '!=', '')
                ->distinct()
                ->orderBy('unit_kerja')
                ->pluck('unit_kerja')
                ->values(),
            'chartApproved' => $this->buildApprovedChartData($allOrders),
            'chartBiaya' => $this->buildBiayaChartData($allOrders),
        ]);
    }

    public function show(Order $order): View
    {
        $order = $this->ownedOrder($order);

        return view('user.orders.show', [
            'order' => $this->mapOrderForDetail($order),
        ]);
    }

    public function previewDocument(Order $order, OrderDocument $document): Response
    {
        $order = $this->ownedOrder($order);

        abort_unless((int) $document->order_id === (int) $order->getKey(), 404);

        return $this->orderDocumentService->preview($document);
    }

    public function scopeOfWorkPdf(Order $order): Response
    {
        $order = $this->ownedOrder($order);
        $scopeOfWork = $order->scopeOfWork;

        abort_if(! $scopeOfWork, 404);

        $scopeOfWork->loadMissing('creator');
        $order->loadMissing([
            'creator',
            'initialWork.outlineAgreement.unitWork',
            'latestHpp.outlineAgreement.unitWork',
        ]);
        $presenter = app(ScopeOfWorkPdfPresenter::class);
        $signaturePath = SignatureImageStorage::imageSource($scopeOfWork->tanda_tangan);
        $creatorName = $presenter->creatorName($scopeOfWork);
        $creatorUnitLabel = $presenter->creatorUnitLabel($order);
        $pdfCache = app(\App\Services\Pdf\GeneratedPdfCache::class);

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

    public function initialWorkPdf(Order $order): Response
    {
        $order = $this->ownedOrder($order);
        $initialWork = $order->initialWork;

        abort_if(! $initialWork, 404);
        $initialWork->loadMissing(['signatures', 'unitWork']);
        $pdfCache = app(\App\Services\Pdf\GeneratedPdfCache::class);
        $allSigned = $initialWork->signatures->isNotEmpty()
            && $initialWork->signatures->every(fn ($signature): bool => $signature->isSigned());

        return $pdfCache->inlineResponse(
            request(),
            'initial-work',
            $pdfCache->initialWorkRevision($order, $initialWork),
            'initial-work-'.$order->nomor_order.'.pdf',
            fn (): string => Pdf::loadView('admin.orders.initial-work-pdf', [
                'order' => $order,
                'initialWork' => $initialWork,
            ])->setPaper('a4', 'portrait')->output(),
            isFinal: $allSigned,
        );
    }

    public function hppPdf(Order $order): Response
    {
        $order = $this->ownedOrder($order);
        $hpp = $order->latestHpp;

        abort_if(! $hpp, 404);

        $hpp->loadMissing([
            'order',
            'outlineAgreement.unitWork.department',
            'creator',
            'signatures.signer:id,name,inisial,nomor_hp',
        ]);

        $finalSignedDocument = $hpp->finalSignedDocumentSignature();

        if ($finalSignedDocument?->hasUploadedSignedDocument()) {
            abort_unless(Storage::disk('public')->exists($finalSignedDocument->signed_document_path), 404);

            return response()->file(
                Storage::disk('public')->path($finalSignedDocument->signed_document_path),
                $this->pdfNoCacheHeaders([
                    'Content-Type' => $finalSignedDocument->signed_document_mime_type ?: (Storage::disk('public')->mimeType($finalSignedDocument->signed_document_path) ?: 'application/octet-stream'),
                    'Content-Disposition' => 'inline; filename="'.$this->safeFilename(
                        $finalSignedDocument->signed_document_original_name ?: basename($finalSignedDocument->signed_document_path)
                    ).'"',
                ]),
            );
        }

        $pdfCache = app(\App\Services\Pdf\GeneratedPdfCache::class);
        $filename = 'hpp-'.$hpp->nomor_order.'.pdf';

        return $pdfCache->inlineResponse(
            request(),
            'hpp-single',
            $pdfCache->hppRevision($hpp),
            $filename,
            fn (): string => Pdf::loadView('admin.hpp.hpppdf', [
                'hpp' => $hpp,
            ])->setPaper('a4', 'landscape')->output(),
            isFinal: $hpp->status === \App\Models\Hpp::STATUS_APPROVED,
            headers: $this->pdfNoCacheHeaders([
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$this->safeFilename($filename).'"',
            ]),
        );
    }

    public function purchaseOrderDocument(Order $order): Response
    {
        $order = $this->ownedOrder($order);
        $path = $order->purchaseOrder?->po_document_path;

        abort_unless($path && Storage::disk('public')->exists($path), 404);

        return response()->file(
            Storage::disk('public')->path($path),
            [
                'Content-Type' => Storage::disk('public')->mimeType($path) ?: 'application/octet-stream',
                'Content-Disposition' => 'inline; filename="'.basename($path).'"',
            ],
        );
    }

    public function qualityControlPdf(Order $order): Response
    {
        $order = $this->ownedOrder($order);
        $report = $order->latestQualityControlReport;

        abort_if(! $report, 404);

        $report->loadMissing(['files', 'signatures']);

        $type = $report->type;
        abort_unless(in_array($type, [QualityControlReport::TYPE_FABRICATION, QualityControlReport::TYPE_REFURBISH], true), 404);

        $paper = $type === QualityControlReport::TYPE_REFURBISH ? 'landscape' : 'portrait';
        $filename = 'qc-'.$type.'-'.$order->nomor_order.'.pdf';
        $pdfCache = app(\App\Services\Pdf\GeneratedPdfCache::class);

        return $pdfCache->inlineResponse(
            request(),
            'quality-control-tracking',
            $pdfCache->qualityControlRevision($order, $report, []),
            $filename,
            fn (): string => Pdf::loadView("admin.orders.workshop.quality-control.pdf.{$type}", [
                'order' => $order,
                'report' => $report,
                'payload' => $report->payload ?: [],
                'filesByCategory' => $report->files->groupBy('category'),
            ])->setPaper('a4', $paper)->output(),
            isFinal: $report->approvalCompleted(),
        );
    }

    public function workshopHandoverPdf(Order $order): Response
    {
        $order = $this->ownedOrder($order);
        $handover = $order->workshopHandover;

        abort_if(! $handover, Response::HTTP_NOT_FOUND);
        abort_unless(
            (int) request()->user()?->id === (int) $handover->recipient_user_id,
            Response::HTTP_FORBIDDEN,
            'Dokumen Serah Terima hanya dapat dibuka oleh PIC User penerima.'
        );

        return app(AdminWorkshopHandoverController::class)->renderPdf($handover);
    }

    public function bastPdf(Order $order, string $termin): Response
    {
        $order = $this->ownedOrder($order);
        $terminType = $termin === 'termin-2' ? 'termin_2' : 'termin_1';

        $lhpp = $order->lhppBasts()
            ->where('termin_type', $terminType)
            ->with([
                'images',
                'garansi',
                'signatures.signer:id,name,inisial',
                'parentLhppBast.images',
                'parentLhppBast.garansi',
                'parentLhppBast.signatures.signer:id,name,inisial',
                'parentLhppBast.purchaseOrder:id,order_id,purchase_order_number',
                'parentLhppBast.order.purchaseOrder:id,order_id,purchase_order_number',
                'purchaseOrder:id,order_id,purchase_order_number',
                'order.purchaseOrder:id,order_id,purchase_order_number',
                'hpp.order',
                'hpp.outlineAgreement.unitWork.department',
                'hpp.creator',
                'hpp.signatures.signer:id,name,inisial',
            ])
            ->firstOrFail();

        $finalDocumentSignature = $lhpp->finalSignedDocumentSignature();

        if ($finalDocumentSignature?->hasUploadedSignedDocument()) {
            abort_unless(Storage::disk('public')->exists($finalDocumentSignature->signed_document_path), Response::HTTP_NOT_FOUND);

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
        $attachedHpp = $lhpp->hpp ?: $order->latestHpp;
        if ($attachedHpp) {
            $attachedHpp->loadMissing([
                'order',
                'outlineAgreement.unitWork.department',
                'creator',
                'signatures.signer:id,name,inisial',
            ]);
        }

        $generatedFilename = BastDisplayLabel::generatedBastPdfFilename(
            $order->nomor_order,
            $terminType,
            $terminType === 'termin_2'
                ? $lhpp->parentLhppBast?->garansi?->garansi_months
                : $lhpp->garansi?->garansi_months,
        );
        $terminOne = $terminType === 'termin_2' ? $lhpp->parentLhppBast : null;
        $terminOneAttachmentPath = $terminOne
            ? $this->bastPdfAttachmentService->pdfPath($terminOne)
            : null;

        $pdfCache = app(\App\Services\Pdf\GeneratedPdfCache::class);
        $bundleRevision = hash('sha256', serialize([
            'tracking-v1',
            $pdfCache->bastSingleRevision($lhpp),
            $pdfCache->fileRevision($attachmentPath),
            $terminOne ? $pdfCache->bastSingleRevision($terminOne) : null,
            $pdfCache->fileRevision($terminOneAttachmentPath),
            $attachedHpp ? $pdfCache->hppRevision($attachedHpp) : null,
        ]));
        $isFinal = $lhpp->approval_status === \App\Models\LhppBast::APPROVAL_APPROVED
            && ($terminOne === null || $terminOne->approval_status === \App\Models\LhppBast::APPROVAL_APPROVED)
            && ($attachedHpp === null || $attachedHpp->status === \App\Models\Hpp::STATUS_APPROVED);

        return $pdfCache->inlineResponse(
            request(),
            'bast-tracking-bundle',
            $bundleRevision,
            $generatedFilename,
            function () use ($pdfCache, $lhpp, $attachmentPath, $terminOne, $terminOneAttachmentPath, $attachedHpp): string {
                $bastPdf = $pdfCache->rememberBinary(
                    'bast-single',
                    $pdfCache->bastSingleRevision($lhpp),
                    fn (): string => Pdf::loadView('pkm.lhpp.pdf', [
                        'lhpp' => $lhpp,
                        'materialItems' => collect($lhpp->material_items ?? []),
                        'serviceItems' => collect($lhpp->service_items ?? []),
                    ])->setPaper('a4', 'portrait')->output(),
                    isFinal: $lhpp->approval_status === \App\Models\LhppBast::APPROVAL_APPROVED,
                );

                $sources = [['type' => 'string', 'content' => $bastPdf]];
                if ($attachmentPath !== null) {
                    $sources[] = ['type' => 'file', 'path' => $attachmentPath];
                }

                if ($terminOne) {
                    $terminOnePdf = $pdfCache->rememberBinary(
                        'bast-single',
                        $pdfCache->bastSingleRevision($terminOne),
                        fn (): string => Pdf::loadView('pkm.lhpp.pdf', [
                            'lhpp' => $terminOne,
                            'materialItems' => collect($terminOne->material_items ?? []),
                            'serviceItems' => collect($terminOne->service_items ?? []),
                        ])->setPaper('a4', 'portrait')->output(),
                        isFinal: $terminOne->approval_status === \App\Models\LhppBast::APPROVAL_APPROVED,
                    );
                    $sources[] = ['type' => 'string', 'content' => $terminOnePdf];

                    if ($terminOneAttachmentPath !== null) {
                        $sources[] = ['type' => 'file', 'path' => $terminOneAttachmentPath];
                    }
                }

                if ($attachedHpp) {
                    $hppPdf = $pdfCache->rememberBinary(
                        'hpp-single',
                        $pdfCache->hppRevision($attachedHpp),
                        fn (): string => Pdf::loadView('admin.hpp.hpppdf', [
                            'hpp' => $attachedHpp,
                        ])->setPaper('a4', 'landscape')->output(),
                        isFinal: $attachedHpp->status === \App\Models\Hpp::STATUS_APPROVED,
                    );
                    $sources[] = ['type' => 'string', 'content' => $hppPdf];
                }

                return count($sources) > 1
                    ? app(PdfMergeService::class)->mergeSources($sources, context: ['controller' => static::class])
                    : $bastPdf;
            },
            isFinal: $isFinal,
        );
    }

    public function previewLpjPpl(Order $order, string $kind, int $termin): Response
    {
        $order = $this->ownedOrder($order);

        abort_unless(in_array($kind, ['lpj', 'ppl'], true), 404);
        abort_unless(in_array($termin, [1, 2], true), 404);

        $terminOne = $order->lhppBasts
            ->where('termin_type', 'termin_1')
            ->first();

        abort_if(! $terminOne?->lpjPpl, 404);

        $path = match ([$kind, $termin]) {
            ['lpj', 1] => $terminOne->lpjPpl->lpj_document_path_termin1,
            ['ppl', 1] => $terminOne->lpjPpl->ppl_document_path_termin1,
            ['lpj', 2] => $terminOne->lpjPpl->lpj_document_path_termin2,
            ['ppl', 2] => $terminOne->lpjPpl->ppl_document_path_termin2,
        };

        abort_if(blank($path), 404);

        $absolutePath = storage_path('app/public/'.ltrim((string) $path, '/'));
        abort_unless(is_file($absolutePath), 404);

        return response()->file($absolutePath);
    }

    private function baseQuery(): Builder
    {
        return Order::query()
            ->with([
                'documents',
                'scopeOfWork',
                'initialWork.signatures.signer:id,name,email,nomor_hp',
                'latestHpp.signatures.signer:id,name,email,nomor_hp',
                'budgetVerification',
                'purchaseOrder',
                'orderWorkshop',
                'latestQualityControlReport.files',
                'latestQualityControlReport.signatures.signer:id,name,email,nomor_hp',
                'lhppBasts' => fn ($query) => $query
                    ->with(['lpjPpl', 'garansi', 'terminTwo.signatures.signer:id,name,email,nomor_hp', 'signatures.signer:id,name,email,nomor_hp'])
                    ->orderBy('id'),
            ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyDashboardFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['notification_number'] !== '', function (Builder $builder) use ($filters): void {
                $needle = addcslashes($filters['notification_number'], '\\%_');

                $builder->where(function (Builder $query) use ($needle): void {
                    $query
                        ->where('nomor_order', 'like', "%{$needle}%")
                        ->orWhere('notifikasi', 'like', "%{$needle}%")
                        ->orWhere('nama_pekerjaan', 'like', "%{$needle}%");
                });
            })
            ->when($filters['order_type'] === 'workshop', function (Builder $builder): void {
                $builder->whereIn('catatan_status', [
                    OrderUserNoteStatus::ApprovedWorkshop->value,
                    OrderUserNoteStatus::ApprovedWorkshopJasa->value,
                ]);
            })
            ->when(
                $filters['order_type'] === 'service',
                fn (Builder $builder) => $builder->where('catatan_status', OrderUserNoteStatus::ApprovedJasa->value)
            )
            ->whereYear('tanggal_order', (int) $filters['year'])
            ->when(
                $filters['unit_work'] !== '',
                fn (Builder $builder) => $builder->where('unit_kerja', $filters['unit_work'])
            );
    }

    /**
     * @return list<int>
     */
    private function dashboardYearOptions(int $currentYear): array
    {
        return Order::query()
            ->whereNotNull('tanggal_order')
            ->get(['tanggal_order'])
            ->map(fn (Order $order): ?int => $order->tanggal_order?->year)
            ->filter()
            ->push($currentYear)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }

    private function ownedOrder(Order $order): Order
    {
        $order->loadMissing([
            'documents',
            'scopeOfWork',
            'initialWork.signatures.signer:id,name,email,nomor_hp',
            'latestHpp.order',
            'latestHpp.outlineAgreement',
            'latestHpp.creator',
            'latestHpp.signatures.signer:id,name,email,nomor_hp',
            'budgetVerification',
            'purchaseOrder',
            'orderWorkshop',
            'workPackages.assignments.pic',
            'latestQualityControlReport.files',
            'latestQualityControlReport.signatures.signer:id,name,email,nomor_hp',
            'workshopHandover',
            'lhppBasts.lpjPpl',
            'lhppBasts.garansi',
            'lhppBasts.terminTwo.signatures.signer:id,name,email,nomor_hp',
            'lhppBasts.signatures.signer:id,name,email,nomor_hp',
        ]);

        return $order;
    }

    /**
     * @return array<string, mixed>
     */
    private function mapOrderForCard(Order $order): array
    {
        $isWorkshopOnly = $this->isWorkshopOnly($order);
        $progress = $this->resolveProgress($order);
        $terminOne = $order->lhppBasts->firstWhere('termin_type', 'termin_1');
        $terminTwo = $order->lhppBasts->firstWhere('termin_type', 'termin_2') ?: $terminOne?->terminTwo;
        $garansi = $terminOne?->garansi;
        $isWithoutWarranty = (int) ($garansi?->garansi_months ?? -1) === 0;
        $terminTwo = $isWithoutWarranty ? null : $terminTwo;
        $abnormalitasDocument = $this->resolveOrderDocumentLink($order, 'abnormalitas');
        $gambarTeknikDocument = $this->resolveOrderDocumentLink($order, 'gambar_teknik');
        $qualityControlDocument = $this->resolveQualityControlDocumentLink($order);
        $isCompleted = match ($order->catatan_status) {
            OrderUserNoteStatus::ApprovedWorkshop,
            OrderUserNoteStatus::ApprovedWorkshopJasa => $order->orderWorkshop?->progress_status === OrderWorkshop::PROGRESS_DONE,
            OrderUserNoteStatus::ApprovedJasa => (int) ($progress['percent'] ?? 0) >= 100,
            default => false,
        };

        return [
            'nomor_order' => $order->nomor_order,
            'notifikasi' => $order->notifikasi,
            'nama_pekerjaan' => $order->nama_pekerjaan,
            'unit_kerja' => $order->unit_kerja,
            'seksi' => $order->seksi,
            'tanggal_order' => $order->tanggal_order?->format('d/m/Y'),
            'prioritas_label' => $order->priorityLabel(),
            'prioritas_badge_classes' => $order->priorityBadgeClasses(),
            'status_label' => $isWorkshopOnly ? $this->resolveWorkshopPhase($order) : $this->resolveCurrentPhase($order),
            'status_tone' => $isWorkshopOnly ? $this->resolveWorkshopPhaseTone($order) : $this->resolveCurrentPhaseTone($order),
            'progress' => $progress,
            'is_completed' => $isCompleted,
            'is_workshop_only' => $isWorkshopOnly,
            'document_completion_percentage' => $order->documentCompletionPercentage(),
            'show_url' => route('user.orders.show', array_merge(['order' => $order], request()->query())),
            'quick_links' => [
                'abnormalitas' => $abnormalitasDocument['url'] ?? null,
                'gambar_teknik' => $gambarTeknikDocument['url'] ?? null,
                'scope_of_work' => $order->scopeOfWork ? route('user.orders.scope-of-work.pdf', $order) : null,
                'hpp' => (! $isWorkshopOnly && $order->latestHpp) ? route('user.orders.hpp.pdf', $order) : null,
                'bast_termin_1' => (! $isWorkshopOnly && $terminOne) ? route('user.orders.bast.pdf', ['order' => $order, 'termin' => 'termin-1']) : null,
                'bast_termin_2' => (! $isWorkshopOnly && $terminTwo) ? route('user.orders.bast.pdf', ['order' => $order, 'termin' => 'termin-2']) : null,
                'quality_control' => $qualityControlDocument['url'] ?? null,
            ],
            'garansi' => $garansi ? [
                'months' => $garansi->garansi_months,
                'end' => $garansi->end_date?->format('d/m/Y'),
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapOrderForDetail(Order $order): array
    {
        $isWorkshopOnly = $this->isWorkshopOnly($order);
        $workshopTask = $this->isWorkshopRouted($order) ? $this->resolveBengkelTask($order) : null;
        $progress = $this->resolveProgress($order);
        $terminOne = $order->lhppBasts->firstWhere('termin_type', 'termin_1');
        $terminTwo = $order->lhppBasts->firstWhere('termin_type', 'termin_2') ?: $terminOne?->terminTwo;
        $lpjPpl = $terminOne?->lpjPpl;
        $garansi = $terminOne?->garansi;
        $isWithoutWarranty = (int) ($garansi?->garansi_months ?? -1) === 0;
        $terminTwo = $isWithoutWarranty ? null : $terminTwo;
        $hppDocument = $this->resolveHppDocumentLink($order);
        $qualityControlDocument = $this->resolveQualityControlDocumentLink($order);
        $initialWorkApproval = $this->resolveInitialWorkApprovalShareInfo($order->initialWork);
        $hppApproval = $this->resolveHppApprovalShareInfo($order->latestHpp);
        $bastTerminOneLabel = BastDisplayLabel::bastLabel('termin_1', $garansi?->garansi_months, false);
        $bastTerminOneApproval = $this->resolveBastApprovalShareInfo($terminOne, $bastTerminOneLabel);
        $bastTerminTwoApproval = $this->resolveBastApprovalShareInfo($terminTwo, 'BAST Termin 2');
        $qualityControlApproval = $this->resolveQualityControlApprovalShareInfo($order->latestQualityControlReport);
        $workshopInfo = $this->buildWorkshopTimelineInfoPayload($order, $workshopTask);
        $workshopHandover = $order->workshopHandover;
        $legacyWorkshopCompleted = $order->orderWorkshop?->legacyCompleted() ?? false;
        $workshopHandoverPdfUrl = $workshopHandover !== null
            && (int) auth()->id() === (int) $workshopHandover->recipient_user_id
            ? route('user.orders.workshop-handover.pdf', $order)
            : null;
        $workshopHandoverRecipientRole = $workshopHandover?->recipient_position_snapshot ?: 'PIC User';
        $workshopHandoverLabel = match (true) {
            $workshopHandover?->status === WorkshopHandover::STATUS_COMPLETED => 'Serah Terima Selesai',
            $workshopHandover?->status === WorkshopHandover::STATUS_WAITING_USER_SIGNATURE => 'Menunggu Tanda Tangan '.$workshopHandoverRecipientRole,
            $legacyWorkshopCompleted => 'Selesai (Pelayanan Material)',
            default => $order->orderWorkshop?->progress_status === OrderWorkshop::PROGRESS_DONE
                ? 'Menunggu Serah Terima'
                : 'Belum siap Serah Terima',
        };
        $workshopHandoverInfo = $this->buildTimelineInfoPayload('Serah Terima', [
            ['label' => 'Status', 'value' => $workshopHandoverLabel],
            ['label' => 'Nomor Dokumen', 'value' => $workshopHandover?->document_no ?: '-'],
            ['label' => $workshopHandoverRecipientRole, 'value' => $workshopHandover?->recipient_name_snapshot ?: '-'],
            ['label' => $legacyWorkshopCompleted ? 'Tanggal Pelayanan Material' : 'Tanggal Serah Terima', 'value' => $workshopHandover?->handed_over_at?->format('d/m/Y H:i')
                ?: $order->orderWorkshop?->legacy_completed_at?->format('d/m/Y H:i')
                ?: '-'],
        ], $workshopHandover?->isCompleted() || $legacyWorkshopCompleted ? 'done' : 'waiting');
        $workshopTimelineItem = [
            'label' => 'Pekerjaan Bengkel',
            'value' => $this->resolveWorkshopTimelineValue($order),
            'detail' => null,
            'tone' => $this->resolveWorkshopTimelineTone($order),
            'info' => $workshopInfo,
        ];
        $documentPreviewItems = [
            [
                'key' => 'hpp',
                'title' => 'HPP',
                'label' => $hppDocument['label'] ?? 'HPP',
                'url' => $hppDocument['url'] ?? null,
                'preview_type' => $hppDocument['preview_type'] ?? 'pdf',
                'icon' => 'file-text',
                'tone' => 'blue',
            ],
            [
                'key' => 'abnormalitas',
                'title' => 'Abnormalitas',
                'label' => $this->resolveOrderDocumentLink($order, 'abnormalitas')['label'] ?? 'Abnormalitas',
                'url' => $this->resolveOrderDocumentLink($order, 'abnormalitas')['url'] ?? null,
                'preview_type' => $this->resolveOrderDocumentLink($order, 'abnormalitas')['preview_type'] ?? 'file',
                'icon' => 'triangle-alert',
                'tone' => 'rose',
            ],
            [
                'key' => 'gambar_teknik',
                'title' => 'Gambar Teknik',
                'label' => $this->resolveOrderDocumentLink($order, 'gambar_teknik')['label'] ?? 'Gambar Teknik',
                'url' => $this->resolveOrderDocumentLink($order, 'gambar_teknik')['url'] ?? null,
                'preview_type' => $this->resolveOrderDocumentLink($order, 'gambar_teknik')['preview_type'] ?? 'file',
                'icon' => 'image',
                'tone' => 'blue',
            ],
            [
                'key' => 'scope_of_work',
                'title' => 'Scope of Work',
                'label' => 'Scope of Work',
                'url' => $order->scopeOfWork ? route('user.orders.scope-of-work.pdf', $order) : null,
                'preview_type' => 'pdf',
                'icon' => 'clipboard-list',
                'tone' => 'emerald',
            ],
            [
                'key' => 'initial_work',
                'title' => 'Initial Work',
                'label' => 'Initial Work',
                'url' => $order->initialWork ? route('user.orders.initial-work.pdf', $order) : null,
                'preview_type' => 'pdf',
                'icon' => 'clipboard-pen-line',
                'tone' => 'violet',
            ],
            [
                'key' => 'quality_control',
                'title' => 'Quality Control',
                'label' => $qualityControlDocument['label'] ?? 'PDF Quality Control',
                'url' => $qualityControlDocument['url'] ?? null,
                'preview_type' => 'pdf',
                'icon' => 'clipboard-check',
                'tone' => 'emerald',
            ],
            [
                'key' => 'workshop_handover',
                'title' => 'Serah Terima Bengkel',
                'label' => $workshopHandover?->document_no ?: 'Serah Terima Bengkel',
                'url' => $workshopHandoverPdfUrl,
                'preview_type' => 'pdf',
                'icon' => 'handshake',
                'tone' => 'emerald',
            ],
            [
                'key' => 'purchase_order',
                'title' => 'Dokumen PO',
                'label' => $order->purchaseOrder?->purchase_order_number ? 'PO : '.$order->purchaseOrder->purchase_order_number : 'Dokumen PO',
                'url' => filled($order->purchaseOrder?->po_document_path) ? route('user.orders.purchase-order.document', $order) : null,
                'preview_type' => $this->detectPreviewTypeFromFilename($order->purchaseOrder?->po_document_path),
                'icon' => 'receipt',
                'tone' => 'emerald',
            ],
            [
                'key' => 'bast_termin_1',
                'title' => $bastTerminOneLabel,
                'label' => $bastTerminOneLabel,
                'url' => $terminOne ? route('user.orders.bast.pdf', ['order' => $order, 'termin' => 'termin-1']) : null,
                'preview_type' => 'pdf',
                'icon' => 'file-badge',
                'tone' => 'orange',
            ],
            [
                'key' => 'bast_termin_2',
                'title' => 'BAST Termin 2',
                'label' => 'BAST Termin 2',
                'url' => $terminTwo ? route('user.orders.bast.pdf', ['order' => $order, 'termin' => 'termin-2']) : null,
                'preview_type' => 'pdf',
                'icon' => 'files',
                'tone' => 'orange',
            ],
            [
                'key' => 'lpj_termin_1',
                'title' => BastDisplayLabel::documentLabel('lpj', 'termin_1', $garansi?->garansi_months),
                'label' => $lpjPpl?->lpj_number_termin1 ?: BastDisplayLabel::documentLabel('lpj', 'termin_1', $garansi?->garansi_months),
                'url' => filled($lpjPpl?->lpj_number_termin1) ? route('user.orders.laporan.preview', ['order' => $order, 'kind' => 'lpj', 'termin' => 1]) : null,
                'preview_type' => $this->detectPreviewTypeFromFilename($lpjPpl?->lpj_document_path_termin1),
                'icon' => 'file-chart-column',
                'tone' => 'slate',
            ],
            [
                'key' => 'ppl_termin_1',
                'title' => BastDisplayLabel::documentLabel('ppl', 'termin_1', $garansi?->garansi_months),
                'label' => $lpjPpl?->ppl_number_termin1 ?: BastDisplayLabel::documentLabel('ppl', 'termin_1', $garansi?->garansi_months),
                'url' => filled($lpjPpl?->ppl_number_termin1) ? route('user.orders.laporan.preview', ['order' => $order, 'kind' => 'ppl', 'termin' => 1]) : null,
                'preview_type' => $this->detectPreviewTypeFromFilename($lpjPpl?->ppl_document_path_termin1),
                'icon' => 'file-bar-chart-2',
                'tone' => 'slate',
            ],
            [
                'key' => 'lpj_termin_2',
                'title' => 'LPJ Termin 2',
                'label' => $lpjPpl?->lpj_number_termin2 ?: 'LPJ Termin 2',
                'url' => filled($lpjPpl?->lpj_number_termin2) ? route('user.orders.laporan.preview', ['order' => $order, 'kind' => 'lpj', 'termin' => 2]) : null,
                'preview_type' => $this->detectPreviewTypeFromFilename($lpjPpl?->lpj_document_path_termin2),
                'icon' => 'file-chart-column',
                'tone' => 'slate',
            ],
            [
                'key' => 'ppl_termin_2',
                'title' => 'PPL Termin 2',
                'label' => $lpjPpl?->ppl_number_termin2 ?: 'PPL Termin 2',
                'url' => filled($lpjPpl?->ppl_number_termin2) ? route('user.orders.laporan.preview', ['order' => $order, 'kind' => 'ppl', 'termin' => 2]) : null,
                'preview_type' => $this->detectPreviewTypeFromFilename($lpjPpl?->ppl_document_path_termin2),
                'icon' => 'file-bar-chart-2',
                'tone' => 'slate',
            ],
        ];

        if ($isWithoutWarranty) {
            $documentPreviewItems = array_values(array_filter(
                $documentPreviewItems,
                fn (array $item): bool => ! in_array($item['key'], ['bast_termin_2', 'lpj_termin_2', 'ppl_termin_2'], true),
            ));
        }

        if ($isWorkshopOnly) {
            $documentPreviewItems = array_values(array_filter(
                $documentPreviewItems,
                fn (array $item): bool => in_array($item['key'], ['abnormalitas', 'gambar_teknik', 'scope_of_work', 'quality_control', 'workshop_handover'], true),
            ));
        }

        $budgetInfo = $this->buildTimelineInfoPayload('Verifikasi Anggaran', [
            ['label' => 'Status', 'value' => $order->budgetVerification?->status_anggaran ?? 'Belum diverifikasi'],
            ['label' => 'Kategori item', 'value' => $order->budgetVerification?->kategori_item ?: '-'],
            ['label' => 'Kategori biaya', 'value' => $order->budgetVerification?->kategori_biaya ?: '-'],
            ['label' => 'Cost element', 'value' => $order->budgetVerification?->cost_element ?: '-'],
            ['label' => 'Keterangan', 'value' => $order->budgetVerification?->catatan ?: '-'],
        ], match ($order->budgetVerification?->status_anggaran) {
            'Tersedia' => 'done',
            'Tidak Tersedia' => 'danger',
            default => 'waiting',
        });
        $purchaseOrderInfo = $this->buildTimelineInfoPayload('Purchase Order', [
            ['label' => 'Nomor PO', 'value' => $order->purchaseOrder?->purchase_order_number ?: '-'],
            ['label' => 'Target selesai', 'value' => $order->purchaseOrder?->target_penyelesaian?->format('d/m/Y') ?: '-'],
            ['label' => 'Keterangan', 'value' => $order->purchaseOrder?->admin_note ?: '-'],
        ], filled($order->purchaseOrder?->purchase_order_number) ? 'done' : 'waiting');
        $garansiInfo = $this->buildTimelineInfoPayload('Garansi', [
            ['label' => 'Durasi', 'value' => $garansi ? sprintf('%s bulan', (int) $garansi->garansi_months) : '-'],
            ['label' => 'Mulai', 'value' => $garansi?->start_date?->format('d/m/Y') ?: '-'],
            ['label' => 'Berakhir', 'value' => $garansi?->end_date?->format('d/m/Y') ?: '-'],
        ], $garansi ? 'done' : 'waiting');

        $timeline = $isWorkshopOnly
            ? [
                [
                    'label' => 'Order Dibuat',
                    'value' => $order->tanggal_order?->format('d/m/Y') ?? '-',
                    'tone' => 'done',
                ],
                [
                    'label' => 'Status',
                    'value' => $order->catatan_status?->label() ?? 'Pending',
                    'tone' => $order->catatan_status && $order->catatan_status !== OrderUserNoteStatus::Pending ? 'done' : 'waiting',
                ],
                $workshopTimelineItem,
                ...($order->latestQualityControlReport ? [[
                    'label' => 'Quality Control',
                    'value' => $qualityControlApproval['label'] ?? 'Quality Control berjalan',
                    'detail' => $qualityControlApproval['timeline_detail'] ?? null,
                    'tone' => ($qualityControlApproval['state'] ?? null) === 'completed' ? 'done' : 'waiting',
                    'approval' => $qualityControlApproval,
                ]] : []),
                [
                    'label' => 'Serah Terima',
                    'value' => $workshopHandoverLabel,
                    'tone' => $workshopHandover?->isCompleted() || $legacyWorkshopCompleted ? 'done' : 'waiting',
                    'info' => $workshopHandoverInfo,
                ],
            ]
            : [
                [
                    'label' => 'Order Dibuat',
                    'value' => $order->tanggal_order?->format('d/m/Y') ?? '-',
                    'tone' => 'done',
                ],
                [
                    'label' => 'Status',
                    'value' => $order->catatan_status?->label() ?? 'Pending',
                    'tone' => $order->catatan_status && $order->catatan_status !== OrderUserNoteStatus::Pending ? 'done' : 'waiting',
                    'approval' => $initialWorkApproval,
                ],
                ...($this->isWorkshopRouted($order) ? [$workshopTimelineItem] : []),
                [
                    'label' => 'HPP',
                    'value' => $order->latestHpp ? (Hpp::statusOptions()[$order->latestHpp->status] ?? ucfirst($order->latestHpp->status)) : 'Belum dibuat',
                    'tone' => $order->latestHpp ? 'done' : 'waiting',
                    'approval' => $hppApproval,
                ],
                [
                    'label' => 'Verifikasi Anggaran',
                    'value' => $order->budgetVerification?->status_anggaran ?? 'Belum diverifikasi',
                    'tone' => match ($order->budgetVerification?->status_anggaran) {
                        'Tersedia' => 'done',
                        'Tidak Tersedia' => 'danger',
                        default => 'waiting',
                    },
                    'info' => $budgetInfo,
                ],
                [
                    'label' => 'Purchase Order',
                    'value' => $order->purchaseOrder?->purchase_order_number ?? 'Belum tersedia',
                    'tone' => filled($order->purchaseOrder?->purchase_order_number) ? 'done' : 'waiting',
                    'info' => $purchaseOrderInfo,
                ],
                [
                    'label' => $bastTerminOneLabel,
                    'value' => $terminOne ? 'Siap dilihat' : 'Belum tersedia',
                    'tone' => $terminOne ? 'done' : 'waiting',
                    'approval' => $bastTerminOneApproval,
                ],
                ...(! $isWithoutWarranty ? [[
                    'label' => 'BAST Termin 2',
                    'value' => $terminTwo ? 'Siap dilihat' : 'Belum tersedia',
                    'tone' => $terminTwo ? 'done' : 'waiting',
                    'approval' => $bastTerminTwoApproval,
                ]] : []),
                [
                    'label' => 'Garansi',
                    'value' => $garansi ? sprintf('%s bulan', (int) $garansi->garansi_months) : 'Belum tersedia',
                    'tone' => $garansi ? 'done' : 'waiting',
                    'info' => $garansiInfo,
                ],
            ];

        return [
            'nomor_order' => $order->nomor_order,
            'notifikasi' => $order->notifikasi,
            'nama_pekerjaan' => $order->nama_pekerjaan,
            'deskripsi' => $isWorkshopOnly ? 'Order pekerjaan bengkel' : $order->deskripsi,
            'unit_kerja' => $order->unit_kerja,
            'seksi' => $order->seksi,
            'tanggal_order' => $order->tanggal_order?->format('d/m/Y'),
            'target_selesai_order' => $order->target_selesai?->format('d/m/Y'),
            'prioritas_label' => $order->priorityLabel(),
            'prioritas_badge_classes' => $order->priorityBadgeClasses(),
            'approval_label' => $order->catatan_status?->label() ?? OrderUserNoteStatus::Pending->label(),
            'approval_note' => $order->catatan,
            'progress' => $progress,
            'timeline' => $timeline,
            'is_workshop_only' => $isWorkshopOnly,
            'is_workshop_routed' => $this->isWorkshopRouted($order),
            'workshop' => [
                'status' => $this->resolveWorkshopTimelineValue($order),
                'task_name' => $workshopTask?->job_name ?: $order->nama_pekerjaan,
                'regu' => $workshopTask?->catatan ?: $order->catatan,
                'pics' => $this->resolveBengkelTaskPicAssignments($workshopTask),
                'preparation_status' => $order->orderWorkshop?->preparation_status,
                'preparation_label' => $order->orderWorkshop?->preparationLabel() ?? 'Belum Memilih Persiapan',
                'preparation_note' => $order->orderWorkshop?->preparation_note,
                'keterangan_progress' => $order->orderWorkshop?->keterangan_progress,
                'catatan' => $order->orderWorkshop?->catatan ?: $order->catatan,
                'packages' => $this->mapWorkshopPackages($order),
            ],
            'quality_control' => [
                'approval' => $qualityControlApproval,
            ],
            'documents' => [
                'abnormalitas' => $this->resolveOrderDocumentLink($order, 'abnormalitas'),
                'gambar_teknik' => $this->resolveOrderDocumentLink($order, 'gambar_teknik'),
                'scope_of_work' => $order->scopeOfWork ? route('user.orders.scope-of-work.pdf', $order) : null,
                'initial_work' => $order->initialWork ? route('user.orders.initial-work.pdf', $order) : null,
                'quality_control' => $qualityControlDocument,
                'workshop_handover' => $workshopHandoverPdfUrl,
                'hpp' => $hppDocument ? $hppDocument['url'] : null,
                'purchase_order' => filled($order->purchaseOrder?->po_document_path) ? route('user.orders.purchase-order.document', $order) : null,
                'bast_termin_1' => $terminOne ? route('user.orders.bast.pdf', ['order' => $order, 'termin' => 'termin-1']) : null,
                'bast_termin_2' => $terminTwo ? route('user.orders.bast.pdf', ['order' => $order, 'termin' => 'termin-2']) : null,
                'lpj_termin_1' => filled($lpjPpl?->lpj_number_termin1) ? [
                    'label' => $lpjPpl->lpj_number_termin1,
                    'url' => route('user.orders.laporan.preview', ['order' => $order, 'kind' => 'lpj', 'termin' => 1]),
                ] : null,
                'ppl_termin_1' => filled($lpjPpl?->ppl_number_termin1) ? [
                    'label' => $lpjPpl->ppl_number_termin1,
                    'url' => route('user.orders.laporan.preview', ['order' => $order, 'kind' => 'ppl', 'termin' => 1]),
                ] : null,
                'lpj_termin_2' => (! $isWithoutWarranty && filled($lpjPpl?->lpj_number_termin2)) ? [
                    'label' => $lpjPpl->lpj_number_termin2,
                    'url' => route('user.orders.laporan.preview', ['order' => $order, 'kind' => 'lpj', 'termin' => 2]),
                ] : null,
                'ppl_termin_2' => (! $isWithoutWarranty && filled($lpjPpl?->ppl_number_termin2)) ? [
                    'label' => $lpjPpl->ppl_number_termin2,
                    'url' => route('user.orders.laporan.preview', ['order' => $order, 'kind' => 'ppl', 'termin' => 2]),
                ] : null,
            ],
            'document_preview_items' => $documentPreviewItems,
            'budget' => [
                'status' => $order->budgetVerification?->status_anggaran ?? 'Belum diverifikasi',
                'kategori_item' => $order->budgetVerification?->kategori_item,
                'kategori_biaya' => $order->budgetVerification?->kategori_biaya,
                'cost_element' => $order->budgetVerification?->cost_element,
                'catatan' => $order->budgetVerification?->catatan,
            ],
            'purchase_order' => [
                'number' => $order->purchaseOrder?->purchase_order_number,
                'target' => $order->purchaseOrder?->target_penyelesaian?->format('d/m/Y'),
                'admin_note' => $order->purchaseOrder?->admin_note,
            ],
            'hpp' => [
                'status' => $order->latestHpp ? (Hpp::statusOptions()[$order->latestHpp->status] ?? ucfirst($order->latestHpp->status)) : 'Belum dibuat',
                'total' => $order->latestHpp?->total_keseluruhan,
                'approval' => $hppApproval,
            ],
            'garansi' => $garansi ? [
                'months' => $garansi->garansi_months,
                'start' => $garansi->start_date?->format('d/m/Y'),
                'end' => $garansi->end_date?->format('d/m/Y'),
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveInitialWorkApprovalShareInfo(?InitialWork $initialWork): ?array
    {
        if (! $initialWork) {
            return null;
        }

        $initialWork->loadMissing('signatures.signer');
        $signatures = $initialWork->signatures->sortBy('step_order')->values();
        $items = $signatures
            ->map(fn (InitialWorkSignature $signature): array => $this->mapApprovalSignatureItem($signature, 'initial_work'))
            ->values();
        $completedSteps = $items->whereIn('status', [InitialWorkSignature::STATUS_SIGNED])->count();

        return $this->buildApprovalModalPayload(
            'Initial Work',
            $initialWork->nomor_order,
            $items,
            $completedSteps,
            $signatures->count(),
            $initialWork->approvalCompleted()
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveHppApprovalShareInfo(?Hpp $hpp): ?array
    {
        if (! $hpp) {
            return null;
        }

        $hpp->loadMissing('signatures.signer');
        $signatures = $hpp->signatures->sortBy('step_order')->values();
        $items = $signatures
            ->map(fn (HppSignature $signature): array => $this->mapApprovalSignatureItem($signature, 'hpp'))
            ->values();
        $completedSteps = $items->whereIn('status', [HppSignature::STATUS_SIGNED, HppSignature::STATUS_SKIPPED])->count();

        return $this->buildApprovalModalPayload(
            'HPP',
            $hpp->nomor_order,
            $items,
            $completedSteps,
            $hpp->approvalStepCount(),
            $hpp->approvalCompleted()
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveBastApprovalShareInfo(?LhppBast $bast, string $title): ?array
    {
        if (! $bast) {
            return null;
        }

        $bast->loadMissing('signatures.signer');
        $signatures = $bast->signatures->sortBy('step_order')->values();
        $items = $signatures
            ->map(fn (LhppBastSignature $signature): array => $this->mapApprovalSignatureItem($signature, 'bast'))
            ->values();
        $completedSteps = $items->whereIn('status', [LhppBastSignature::STATUS_SIGNED, LhppBastSignature::STATUS_SKIPPED])->count();

        return $this->buildApprovalModalPayload(
            $title,
            $bast->nomor_order,
            $items,
            $completedSteps,
            $bast->approvalStepCount(),
            $bast->approvalCompleted()
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveQualityControlApprovalShareInfo(?QualityControlReport $report): ?array
    {
        if (! $report) {
            return null;
        }

        $report->loadMissing('signatures');

        $makerSignature = $report->makerSignature();
        $makerName = trim((string) ($makerSignature['signer_name'] ?? ''));
        $makerSignedAt = $makerSignature['signed_at'] ?? null;
        $makerSigned = $report->status === QualityControlReport::STATUS_SUBMITTED
            && $report->hasValidMakerSignature();

        $approvalSignatures = $report->signatures
            ->whereIn('role_key', [
                QualityControlSignature::ROLE_WORKSHOP_MANAGER,
                QualityControlSignature::ROLE_USER_MANAGER,
            ])
            ->sortBy('step_order')
            ->values();
        $signaturesByRole = $approvalSignatures->keyBy('role_key');
        $activeSignature = $approvalSignatures
            ->first(fn (QualityControlSignature $signature): bool => $signature->isPending());
        $missingSignature = $approvalSignatures
            ->firstWhere('status', QualityControlSignature::STATUS_MISSING);
        $completedSteps = $report->approvalSignedCount();
        $totalSteps = $report->approvalStepCount();
        $signatureLinks = $approvalSignatures
            ->filter(
                fn (QualityControlSignature $signature): bool => $signature->isPending()
                    && ! $signature->tokenExpired()
                    && filled($signature->approvalUrl())
            )
            ->map(fn (QualityControlSignature $signature): array => [
                'step' => ((int) $signature->step_order) + 1,
                'role_label' => $signature->role_label,
                'signer_name' => $signature->signer_name,
                'status' => $signature->status,
                'status_label' => 'Menunggu TTD',
                'link' => $signature->approvalUrl(),
                'whatsapp_url' => ApprovalWhatsappLink::forQualityControl($signature),
                'expires_at' => $signature->token_expires_at?->format('d/m/Y H:i'),
                'is_expired' => $signature->tokenExpired(),
                'is_active' => $signature->isPending(),
            ])
            ->values()
            ->all();
        $makerStep = [
            'step' => 1,
            'role_label' => 'Pembuat QC',
            'signer_name' => $makerName ?: '-',
            'status' => $makerSigned ? QualityControlSignature::STATUS_SIGNED : QualityControlSignature::STATUS_PENDING,
            'status_label' => $makerSigned ? 'Sudah TTD' : 'Belum TTD',
            'signed_at' => filled($makerSignedAt) ? (string) $makerSignedAt : null,
            'link' => null,
            'whatsapp_url' => null,
            'expires_at' => null,
            'is_active' => false,
            'is_expired' => false,
        ];
        $steps = collect([
            $makerStep,
            ...collect([
                [QualityControlSignature::ROLE_WORKSHOP_MANAGER, 'Manager Workshop'],
                [QualityControlSignature::ROLE_USER_MANAGER, 'Manager User'],
            ])->map(function (array $role) use ($signaturesByRole): array {
                $signature = $signaturesByRole->get($role[0]);

                return [
                    'step' => $role[0] === QualityControlSignature::ROLE_WORKSHOP_MANAGER ? 2 : 3,
                    'role_label' => $signature?->displayRoleLabel() ?: $role[1],
                    'signer_name' => $signature?->signer_name ?: '-',
                    'status' => $signature?->status ?: QualityControlSignature::STATUS_MISSING,
                    'status_label' => ! $signature
                        ? 'Signer belum lengkap'
                        : match ($signature->status) {
                            QualityControlSignature::STATUS_SIGNED => 'Sudah TTD',
                            QualityControlSignature::STATUS_PENDING => $signature->tokenExpired() ? 'Token kedaluwarsa' : 'Menunggu TTD',
                            QualityControlSignature::STATUS_LOCKED => 'Belum aktif',
                            QualityControlSignature::STATUS_MISSING => 'Signer belum lengkap',
                            default => ucfirst((string) $signature->status),
                        },
                    'signed_at' => $signature?->signed_at?->format('d/m/Y H:i'),
                    'link' => $signature?->approvalUrl(),
                ];
            })->all(),
        ])->values()->all();

        $isCompleted = $makerSigned && $report->approvalCompleted();
        $state = match (true) {
            $isCompleted => 'completed',
            $missingSignature !== null => 'missing',
            $activeSignature !== null && $activeSignature->tokenExpired() => 'expired',
            $activeSignature !== null => 'pending',
            default => 'none',
        };
        $label = match ($state) {
            'completed' => 'Approval QC selesai',
            'missing' => 'Signer QC belum lengkap',
            'expired' => 'Token TTD QC kedaluwarsa',
            'pending' => 'Menunggu TTD QC',
            default => 'Belum ada token aktif',
        };
        $nextText = match (true) {
            $activeSignature !== null => trim(sprintf(
                '%s - %s',
                $activeSignature->role_label,
                $activeSignature->signer_name ?: '-',
            )),
            $missingSignature !== null => trim(sprintf(
                '%s belum ditemukan',
                $missingSignature->role_label,
            )),
            $isCompleted => 'Semua signer QC sudah selesai.',
            default => 'Menunggu token TTD QC dibuat.',
        };
        $timelineDetail = match ($state) {
            'completed' => sprintf('Approval QC selesai (%d/%d).', $completedSteps, $totalSteps),
            'missing' => sprintf('Approval QC %d/%d - %s.', $completedSteps, $totalSteps, $nextText),
            'pending', 'expired' => sprintf('Approval QC %d/%d - menunggu %s.', $completedSteps, $totalSteps, $nextText),
            default => 'Approval QC belum berjalan.',
        };
        $modalItems = collect([$makerStep])
            ->merge($approvalSignatures->map(
                fn (QualityControlSignature $signature): array => $this->mapApprovalSignatureItem($signature, 'quality_control', 1)
            ))
            ->values();
        $modalPayload = $this->buildApprovalModalPayload(
            'Quality Control',
            $report->order?->nomor_order,
            $modalItems,
            $completedSteps,
            $totalSteps,
            $isCompleted
        );

        return [
            ...$modalPayload,
            'state' => $state,
            'label' => $label,
            'completed_steps' => $completedSteps,
            'total_steps' => $totalSteps,
            'next_text' => $nextText,
            'timeline_detail' => $timelineDetail,
            'links' => $signatureLinks,
            'steps' => $steps,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function buildApprovalModalPayload(
        string $title,
        ?string $documentNumber,
        Collection $items,
        int $completedSteps,
        int $totalSteps,
        bool $completed,
    ): array {
        $activeItem = $items->first(fn (array $item): bool => (bool) ($item['is_active'] ?? false));
        $missingItem = $items->first(fn (array $item): bool => ($item['status'] ?? null) === 'missing');
        $expiredItem = $items->first(fn (array $item): bool => (bool) ($item['is_expired'] ?? false) && ($item['status'] ?? null) === 'pending');
        $state = match (true) {
            $completed => 'completed',
            $missingItem !== null => 'missing',
            $expiredItem !== null => 'expired',
            $activeItem !== null => 'pending',
            $totalSteps > 0 => 'in_review',
            default => 'none',
        };
        $label = match ($state) {
            'completed' => 'Selesai',
            'missing' => 'Signer belum lengkap',
            'expired' => 'Token kedaluwarsa',
            'pending' => 'Menunggu TTD',
            'in_review' => 'In Review',
            default => 'Belum ada alur',
        };
        $progressPercent = $totalSteps > 0
            ? (int) round(($completedSteps / max(1, $totalSteps)) * 100)
            : 0;

        return [
            'title' => $title,
            'document_number' => $documentNumber,
            'summary' => trim(sprintf('%s dari %s tanda tangan selesai.', $completedSteps, $totalSteps)),
            'state' => $state,
            'label' => $label,
            'completed_steps' => $completedSteps,
            'total_steps' => $totalSteps,
            'progress_percent' => $progressPercent,
            'items' => $items->values()->all(),
            'links' => $items
                ->filter(fn (array $item): bool => (bool) ($item['is_active'] ?? false) && filled($item['link'] ?? null))
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<int, array{label: string, value: mixed}>  $rows
     * @return array<string, mixed>
     */
    private function buildTimelineInfoPayload(string $title, array $rows, string $tone = 'waiting'): array
    {
        return [
            'title' => $title,
            'tone' => $tone,
            'rows' => collect($rows)
                ->map(fn (array $row): array => [
                    'label' => $row['label'],
                    'value' => filled($row['value']) ? (string) $row['value'] : '-',
                ])
                ->values()
                ->all(),
        ];
    }

    private function buildWorkshopTimelineInfoPayload(Order $order, ?BengkelTask $workshopTask): array
    {
        $workshop = $order->orderWorkshop;
        $preparationLabel = $workshop?->preparationLabel() ?? 'Belum Memilih Persiapan';
        $progressLabel = $this->resolveWorkshopTimelineValue($order);
        $packages = $this->mapWorkshopPackages($order);
        $summary = match (true) {
            $workshop?->progress_status === OrderWorkshop::PROGRESS_DONE => 'Pekerjaan bengkel sudah selesai dan siap masuk tahap berikutnya.',
            $workshop?->preparationCompleted() => 'Persiapan Order selesai; status pekerjaan mengikuti progress bengkel.',
            default => $preparationLabel,
        };
        $workers = $packages === [] ? $this->resolveBengkelTaskPicAssignments($workshopTask) : [];
        $rows = [
            ['label' => 'Persiapan Order', 'value' => $preparationLabel],
            ['label' => 'Progress Pekerjaan', 'value' => $progressLabel],
            ['label' => 'Regu', 'value' => $workshopTask?->catatan ?: $order->catatan ?: '-'],
            ['label' => 'Catatan Persiapan', 'value' => $workshop?->preparation_note ?: '-'],
            ['label' => 'Catatan Progress', 'value' => $workshop?->keterangan_progress ?: '-'],
        ];

        if ($packages === []) {
            array_splice($rows, 3, 0, [[
                'label' => 'Dikerjakan Oleh',
                'value' => $workers !== [] ? count($workers).' PIC' : 'Belum ada PIC',
            ]]);
        }

        return [
            ...$this->buildTimelineInfoPayload('Pekerjaan Bengkel', $rows, $this->resolveWorkshopTimelineTone($order)),
            'headline' => $progressLabel,
            'summary' => $summary,
            'badge' => $preparationLabel,
            'workers' => $workers,
            'packages' => $packages,
        ];
    }

    private function resolveWorkshopTimelineValue(Order $order): string
    {
        $workshop = $order->orderWorkshop;

        if ($workshop?->progress_status === OrderWorkshop::PROGRESS_DONE) {
            return 'Pekerjaan Selesai';
        }

        if (! $workshop?->preparationCompleted()) {
            return $workshop?->preparationLabel() ?? 'Belum Memilih Persiapan';
        }

        return $workshop->progress_status
            ? $this->resolveWorkshopPhase($order)
            : $workshop->preparationLabel();
    }

    private function resolveWorkshopTimelineTone(Order $order): string
    {
        return match ($order->orderWorkshop?->progress_status) {
            OrderWorkshop::PROGRESS_DONE => 'done',
            OrderWorkshop::PROGRESS_PENDING => 'danger',
            default => 'waiting',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function mapApprovalSignatureItem(object $signature, string $type, int $stepOffset = 0): array
    {
        $status = (string) ($signature->status ?? '');
        $isExpired = method_exists($signature, 'tokenExpired') && $signature->tokenExpired();
        $approvalUrl = method_exists($signature, 'approvalUrl') ? $signature->approvalUrl() : null;
        $isActive = $status === 'pending' && filled($approvalUrl) && ! $isExpired;
        $roleLabel = method_exists($signature, 'displayRoleLabel')
            ? $signature->displayRoleLabel()
            : (string) ($signature->role_label ?? '-');
        $signerName = $signature instanceof HppSignature
            ? $signature->displaySignerName()
            : (string) (
                $signature->signer_name_snapshot
                ?? $signature->signer_name
                ?? $signature->signer?->name
                ?? '-'
            );

        return [
            'step' => ((int) ($signature->step_order ?? 0)) + $stepOffset,
            'role_label' => $roleLabel,
            'signer_name' => $signerName !== '' ? $signerName : '-',
            'status' => $status,
            'status_label' => $this->approvalStatusLabel($status, $isExpired),
            'link' => $isActive ? $approvalUrl : null,
            'whatsapp_url' => $isActive ? $this->approvalWhatsappUrl($signature, $type) : null,
            'expires_at' => $signature->token_expires_at?->format('d/m/Y H:i'),
            'signed_at' => $signature->signed_at?->format('d/m/Y H:i'),
            'is_active' => $isActive,
            'is_expired' => $isExpired,
            'delegated_from_name' => $signature->delegated_from_name ?? null,
            'delegation_reason' => $signature->delegation_reason ?? null,
        ];
    }

    private function approvalStatusLabel(string $status, bool $isExpired): string
    {
        return match ($status) {
            'signed' => 'Sudah TTD',
            'pending' => $isExpired ? 'Token kedaluwarsa' : 'Menunggu TTD',
            'locked' => 'Belum aktif',
            'missing' => 'Signer belum lengkap',
            'skipped' => 'Dilewati',
            default => ucfirst($status ?: '-'),
        };
    }

    private function approvalWhatsappUrl(object $signature, string $type): ?string
    {
        return match ($type) {
            'initial_work' => $signature instanceof InitialWorkSignature ? ApprovalWhatsappLink::forInitialWork($signature) : null,
            'hpp' => $signature instanceof HppSignature ? ApprovalWhatsappLink::forHpp($signature) : null,
            'bast' => $signature instanceof LhppBastSignature ? ApprovalWhatsappLink::forBast($signature) : null,
            'quality_control' => $signature instanceof QualityControlSignature ? ApprovalWhatsappLink::forQualityControl($signature) : null,
            default => null,
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveOrderDocumentLink(Order $order, string $type): ?array
    {
        $document = $order->documents
            ->first(fn (OrderDocument $item) => $item->jenis_dokumen?->value === $type);

        if (! $document) {
            return null;
        }

        return [
            'label' => $document->jenis_dokumen?->label() ?? ucfirst(str_replace('_', ' ', $type)),
            'url' => route('user.orders.documents.preview', ['order' => $order, 'document' => $document]),
            'preview_type' => $this->detectPreviewTypeFromFilename($document->nama_file_asli ?: $document->path_file),
        ];
    }

    /**
     * @return array<string, string>|array<string, mixed>|null
     */
    private function resolveHppDocumentLink(Order $order): ?array
    {
        $hpp = $order->latestHpp;

        if (! $hpp) {
            return null;
        }

        $previewType = 'pdf';
        $finalSignedDocument = $hpp->finalSignedDocumentSignature();

        if ($finalSignedDocument?->hasUploadedSignedDocument()) {
            $previewType = $this->detectPreviewTypeFromFilename(
                $finalSignedDocument->signed_document_original_name ?: $finalSignedDocument->signed_document_path
            );
        }

        return [
            'label' => $hpp->hasFinalSignedDocument() ? 'HPP Final DIROPS' : 'HPP PDF',
            'url' => route('user.orders.hpp.pdf', $order),
            'preview_type' => $previewType,
        ];
    }

    /**
     * @return array<string, string>|null
     */
    private function resolveQualityControlDocumentLink(Order $order): ?array
    {
        $report = $order->latestQualityControlReport;

        if (! $report) {
            return null;
        }

        $typeLabel = $report->type === QualityControlReport::TYPE_REFURBISH
            ? 'Refurbish'
            : 'Fabrication';

        return [
            'label' => $report->report_no ?: 'QC '.$typeLabel,
            'url' => route('user.orders.quality-control.pdf', $order),
            'preview_type' => 'pdf',
        ];
    }

    private function detectPreviewTypeFromFilename(?string $filename): string
    {
        $extension = strtolower((string) pathinfo((string) $filename, PATHINFO_EXTENSION));

        return match ($extension) {
            'jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg' => 'image',
            'pdf' => 'pdf',
            default => 'file',
        };
    }

    private function isWorkshopOnly(Order $order): bool
    {
        return $order->catatan_status === OrderUserNoteStatus::ApprovedWorkshop;
    }

    private function isWorkshopRouted(Order $order): bool
    {
        return in_array($order->catatan_status, [
            OrderUserNoteStatus::ApprovedWorkshop,
            OrderUserNoteStatus::ApprovedWorkshopJasa,
        ], true);
    }

    private function resolveBengkelTask(Order $order): ?BengkelTask
    {
        return BengkelTask::query()
            ->where('order_id', $order->id)
            ->latest('id')
            ->first();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function resolveBengkelTaskPicAssignments(?BengkelTask $task): array
    {
        if (! $task) {
            return [];
        }

        $profiles = collect($task->person_in_charge_profiles ?? [])
            ->filter(fn ($profile): bool => is_array($profile) && filled($profile['name'] ?? null))
            ->values();

        $picIds = $profiles
            ->pluck('id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        $picsById = $picIds->isNotEmpty()
            ? BengkelPic::query()->whereIn('id', $picIds->all())->get()->keyBy('id')
            : collect();

        return $profiles
            ->map(function (array $profile) use ($picsById): array {
                $picId = isset($profile['id']) ? (int) $profile['id'] : null;
                $currentPic = $picId ? $picsById->get($picId) : null;
                $name = (string) ($currentPic?->name ?? $profile['name'] ?? '-');
                $descriptions = collect($profile['work_descriptions'] ?? [])
                    ->map(fn ($description): string => trim((string) $description))
                    ->filter()
                    ->values()
                    ->all();

                return [
                    'name' => $name,
                    'initials' => collect(explode(' ', $name))
                        ->filter()
                        ->take(2)
                        ->map(fn ($part): string => mb_strtoupper(mb_substr($part, 0, 1)))
                        ->implode('') ?: '?',
                    'avatar_url' => $currentPic?->avatar_url ?? ($profile['avatar_url'] ?? null),
                    'avatar_position' => $currentPic?->avatar_object_position
                        ?? sprintf('%d%% %d%%', (int) ($profile['avatar_position_x'] ?? 50), (int) ($profile['avatar_position_y'] ?? 50)),
                    'work_descriptions' => $descriptions,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{name: string, pics: array<int, array{name: string, initials: string, avatar_url: ?string, avatar_position: string}>}>
     */
    private function mapWorkshopPackages(Order $order): array
    {
        if (! $this->isWorkshopRouted($order)) {
            return [];
        }

        return $order->workPackages
            ->sortBy('sequence')
            ->map(function (WorkshopWorkPackage $package): array {
                return [
                    'name' => $package->job_name,
                    'pics' => $package->assignments
                        ->map(function ($assignment): array {
                            $name = (string) ($assignment->pic_name_snapshot ?: 'PIC Bengkel');

                            return [
                                'name' => $name,
                                'initials' => collect(explode(' ', $name))
                                    ->filter()
                                    ->take(2)
                                    ->map(fn ($part): string => mb_strtoupper(mb_substr($part, 0, 1)))
                                    ->implode('') ?: '?',
                                'avatar_url' => $assignment->pic?->avatar_url,
                                'avatar_position' => sprintf(
                                    '%d%% %d%%',
                                    (int) ($assignment->avatar_position_x ?? 50),
                                    (int) ($assignment->avatar_position_y ?? 50),
                                ),
                            ];
                        })
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();
    }

    private function resolveWorkshopPhase(Order $order): string
    {
        $readiness = app(WorkshopReadiness::class)->resolve($order->orderWorkshop);

        if (! $readiness['can_advance']) {
            return $readiness['label'];
        }

        $progressStatus = $order->orderWorkshop?->progress_status;

        if ($progressStatus === OrderWorkshop::PROGRESS_QUALITY_CONTROL) {
            $report = $order->latestQualityControlReport;

            if ($report?->hasApprovalStarted() && ! $report->approvalCompleted()) {
                return 'Menunggu Approval QC';
            }

            return 'Quality Control';
        }

        if ($progressStatus === OrderWorkshop::PROGRESS_DONE) {
            return 'Pekerjaan Selesai – Menunggu Serah Terima';
        }

        if ($progressStatus) {
            return OrderWorkshop::progressOptions()[$progressStatus] ?? ucfirst(str_replace('_', ' ', $progressStatus));
        }

        return $order->orderWorkshop?->preparationLabel() ?? 'Belum Memilih Persiapan';
    }

    private function resolveWorkshopPhaseTone(Order $order): string
    {
        return match ($order->orderWorkshop?->progress_status) {
            OrderWorkshop::PROGRESS_DONE => 'emerald',
            OrderWorkshop::PROGRESS_QUALITY_CONTROL, OrderWorkshop::PROGRESS_IN_PROGRESS => 'blue',
            OrderWorkshop::PROGRESS_PENDING => 'orange',
            OrderWorkshop::PROGRESS_MENUNGGU_JADWAL => 'amber',
            default => 'slate',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveProgress(Order $order): array
    {
        $isEmergency = Order::priorityPrimaryFor($order->prioritas) === 'emergency';
        $initialWork = $order->initialWork;
        $purchaseOrder = $order->purchaseOrder;

        if ($isEmergency && $initialWork) {
            return [
                'percent' => (int) ($initialWork->progress_pekerjaan ?? 0),
                'source' => 'Initial Work',
                'target' => $initialWork->target_penyelesaian?->format('d/m/Y'),
                'note' => $initialWork->admin_note ?: $initialWork->vendor_note,
            ];
        }

        return [
            'percent' => (int) ($purchaseOrder?->progress_pekerjaan ?? 0),
            'source' => 'Purchase Order',
            'target' => $purchaseOrder?->target_penyelesaian?->format('d/m/Y'),
            'note' => $purchaseOrder?->admin_note ?: $purchaseOrder?->vendor_note,
        ];
    }

    private function resolveCurrentPhase(Order $order): string
    {
        $terminOne = $order->lhppBasts->firstWhere('termin_type', 'termin_1');
        $terminTwo = $order->lhppBasts->firstWhere('termin_type', 'termin_2') ?: $terminOne?->terminTwo;
        $garansiMonths = $terminOne?->garansi?->garansi_months;
        $terminTwo = BastDisplayLabel::isWithoutWarranty($garansiMonths) ? null : $terminTwo;

        return match (true) {
            $terminTwo !== null => 'Termin 2 berjalan',
            $terminOne !== null => BastDisplayLabel::isWithoutWarranty($garansiMonths) ? 'BAST berjalan' : 'Termin 1 berjalan',
            filled($order->purchaseOrder?->purchase_order_number) => 'PO tersedia',
            $order->budgetVerification !== null => 'Verifikasi anggaran',
            $order->latestHpp !== null => 'HPP tersedia',
            $order->initialWork !== null => 'Initial Work tersedia',
            default => 'Order diproses',
        };
    }

    private function resolveCurrentPhaseTone(Order $order): string
    {
        return match (true) {
            $order->lhppBasts->isNotEmpty() => 'emerald',
            filled($order->purchaseOrder?->purchase_order_number) => 'blue',
            $order->budgetVerification?->status_anggaran === 'Tidak Tersedia' => 'rose',
            $order->budgetVerification?->status_anggaran === 'Tersedia' => 'emerald',
            $order->latestHpp !== null => 'amber',
            default => 'slate',
        };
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
     * @param  Collection<int, Order>  $orders
     * @return array<string, array<int, int|string|float>>
     */
    private function buildApprovedChartData($orders): array
    {
        $approvedStatuses = [
            OrderUserNoteStatus::ApprovedJasa,
            OrderUserNoteStatus::ApprovedWorkshop,
            OrderUserNoteStatus::ApprovedWorkshopJasa,
        ];

        $grouped = $orders
            ->filter(fn (Order $order) => in_array($order->catatan_status, $approvedStatuses, true))
            ->groupBy(fn (Order $order) => $order->unit_kerja ?: 'Tanpa Unit')
            ->map(fn ($items, $unit) => [
                'label' => (string) $unit,
                'value' => $items->count(),
            ])
            ->sortByDesc('value')
            ->take(10)
            ->values();

        return [
            'labels' => $grouped->pluck('label')->all(),
            'values' => $grouped->pluck('value')->all(),
        ];
    }

    /**
     * @param  Collection<int, Order>  $orders
     * @return array<string, array<int, int|string|float>>
     */
    private function buildBiayaChartData($orders): array
    {
        $grouped = $orders
            ->filter(fn (Order $order) => $order->latestHpp !== null)
            ->groupBy(fn (Order $order) => $order->unit_kerja ?: 'Tanpa Unit')
            ->map(function ($items, $unit): array {
                $total = $items->sum(
                    fn (Order $order) => (float) ($order->latestHpp?->total_keseluruhan ?? 0)
                );

                return [
                    'label' => (string) $unit,
                    'value' => round($total, 2),
                ];
            })
            ->sortByDesc('value')
            ->take(10)
            ->values();

        return [
            'labels' => $grouped->pluck('label')->all(),
            'values' => $grouped->pluck('value')->all(),
        ];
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
}
