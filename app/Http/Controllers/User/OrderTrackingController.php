<?php

namespace App\Http\Controllers\User;

use App\Domain\Orders\Enums\OrderUserNoteStatus;
use App\Http\Controllers\Admin\WorkshopHandoverController as AdminWorkshopHandoverController;
use App\Http\Controllers\Controller;
use App\Models\Hpp;
use App\Models\LhppBast;
use App\Models\Order;
use App\Models\OrderDocument;
use App\Models\OrderWorkshop;
use App\Models\QualityControlReport;
use App\Services\Orders\OrderDocumentService;
use App\Services\Pkm\BastPdfAttachmentService;
use App\Support\BastDisplayLabel;
use App\Support\PdfMergeService;
use App\Support\PrivateDocumentStorage;
use App\Support\ScopeOfWorkPdfPresenter;
use App\Support\SignatureImageStorage;
use App\Support\User\OrderTrackingPresenter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class OrderTrackingController extends Controller
{
    public function __construct(
        private readonly OrderDocumentService $orderDocumentService,
        private readonly BastPdfAttachmentService $bastPdfAttachmentService,
        private readonly OrderTrackingPresenter $presenter,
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
            ->map(fn (Order $order) => $this->presenter->mapOrderForCard($order))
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
                && (int) ($this->presenter->resolveProgress($order)['percent'] ?? 0) >= 100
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
            'chartApproved' => $this->presenter->buildApprovedChartData($allOrders),
            'chartBiaya' => $this->presenter->buildBiayaChartData($allOrders),
        ]);
    }

    public function show(Order $order): View
    {
        $order = $this->ownedOrder($order);

        return view('user.orders.show', [
            'order' => $this->presenter->mapOrderForDetail($order),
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
            $absolutePath = PrivateDocumentStorage::path($finalSignedDocument->signed_document_path);
            abort_unless($absolutePath !== null, 404);

            return response()->file(
                $absolutePath,
                $this->pdfNoCacheHeaders([
                    'Content-Type' => $finalSignedDocument->signed_document_mime_type ?: (PrivateDocumentStorage::mimeType($finalSignedDocument->signed_document_path) ?: 'application/octet-stream'),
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
        Gate::authorize('viewPdf', $handover);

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
            $absolutePath = PrivateDocumentStorage::path($finalDocumentSignature->signed_document_path);
            abort_unless($absolutePath !== null, Response::HTTP_NOT_FOUND);

            return response()->file(
                $absolutePath,
                [
                    'Content-Type' => $finalDocumentSignature->signed_document_mime_type
                        ?: (PrivateDocumentStorage::mimeType($finalDocumentSignature->signed_document_path) ?: 'application/octet-stream'),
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
}
