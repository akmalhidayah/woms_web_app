<?php

namespace App\Http\Controllers\Pkm;

use App\Domain\Orders\Enums\OrderDocumentType;
use App\Http\Controllers\Controller;
use App\Models\Hpp;
use App\Models\LhppBast;
use App\Models\Order;
use App\Services\Orders\OrderDocumentService;
use App\Services\Pkm\BastPdfAttachmentService;
use App\Services\Pkm\PkmDocumentQueryService;
use App\Support\PdfMergeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class DocumentsController extends Controller
{
    public function __construct(
        private readonly OrderDocumentService $documentService,
        private readonly PkmDocumentQueryService $documentQueryService,
        private readonly BastPdfAttachmentService $bastPdfAttachmentService,
    ) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->string('notification_number'));
        $status = trim((string) $request->string('status'));

        $query = Order::query()
            ->with([
                'documents',
                'latestHpp' => fn ($query) => $query->select([
                    'hpps.id',
                    'hpps.order_id',
                    'hpps.nomor_order',
                    'hpps.total_keseluruhan',
                ]),
                'latestPurchaseOrder' => fn ($query) => $query->select([
                    'purchase_orders.id',
                    'purchase_orders.order_id',
                    'purchase_orders.purchase_order_number',
                    'purchase_orders.po_document_path',
                ]),
                'lhppBasts' => fn ($query) => $query
                    ->select([
                        'id',
                        'order_id',
                        'termin_type',
                        'approval_status',
                        'nomor_order',
                        'deskripsi_pekerjaan',
                        'purchase_order_number',
                        'total_aktual_biaya',
                        'termin_1_nilai',
                        'termin_2_nilai',
                        'termin1_status',
                        'termin2_status',
                    ])
                    ->where('termin_type', 'termin_1')
                    ->with([
                        'terminTwo:id,order_id,parent_lhpp_bast_id,termin_type,nomor_order',
                        'lpjPpl:id,lhpp_bast_id,lpj_document_path_termin1,ppl_document_path_termin1,lpj_document_path_termin2,ppl_document_path_termin2',
                        'garansi:id,lhpp_bast_id,start_date,end_date,garansi_months',
                    ]),
            ])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $builder) use ($search): void {
                    $builder
                        ->where('nomor_order', 'like', "%{$search}%")
                        ->orWhere('notifikasi', 'like', "%{$search}%")
                        ->orWhere('nama_pekerjaan', 'like', "%{$search}%");
                });
            })
            ->latest('id');

        $this->documentQueryService->applyBaseScope($query);
        $this->documentQueryService->applyStatusFilter($query, $status);

        $rows = $query
            ->paginate(10)
            ->through(function (Order $order): array {
                /** @var LhppBast|null $terminOne */
                $terminOne = $order->lhppBasts->first();
                $lpjPpl = $terminOne?->lpjPpl;
                $garansi = $terminOne?->garansi;

                $hasHpp = (bool) $order->latestHpp;
                $hasPo = (bool) $order->latestPurchaseOrder?->po_document_path;
                $hasBast = $terminOne?->approval_status === LhppBast::APPROVAL_APPROVED;
                $hasAbnormalitas = $order->documents->contains(
                    fn ($document): bool => $document->jenis_dokumen === OrderDocumentType::Abnormalitas
                );
                $hasLpjPpl = (bool) ($lpjPpl?->lpj_document_path_termin1 && $lpjPpl?->ppl_document_path_termin1);
                $isWithoutWarranty = (int) ($garansi?->garansi_months ?? -1) === 0;

                $isComplete = $hasAbnormalitas && $hasHpp && $hasPo && $hasBast && $hasLpjPpl;

                $paidPercent = 0;
                $paidAmount = 0;

                if ($isWithoutWarranty && ($terminOne?->termin1_status ?? 'belum') === 'sudah') {
                    $paidPercent = 100;
                    $paidAmount = (float) ($terminOne?->total_aktual_biaya ?? 0);
                } elseif (($terminOne?->termin2_status ?? 'belum') === 'sudah') {
                    $paidPercent = 100;
                    $paidAmount = (float) ($terminOne?->total_aktual_biaya ?? 0);
                } elseif (($terminOne?->termin1_status ?? 'belum') === 'sudah') {
                    $paidPercent = 95;
                    $paidAmount = (float) ($terminOne?->termin_1_nilai ?? 0);
                }

                return [
                    'id' => $order->id,
                    'nomor_order' => $order->nomor_order,
                    'notification_number' => $order->notifikasi,
                    'created_at' => $order->created_at,
                    'job_name' => $order->nama_pekerjaan,
                    'unit_kerja' => $order->unit_kerja,
                    'seksi' => $order->seksi,
                    'purchase_order_number' => $order->latestPurchaseOrder?->purchase_order_number,
                    'merged_document_url' => $hasAbnormalitas || $hasHpp || $hasPo || $hasBast
                        ? route('pkm.laporan.merged-documents', ['order' => $order->nomor_order])
                        : null,
                    'lpj_url_termin1' => ($lpjPpl?->lpj_document_path_termin1)
                        ? route('pkm.laporan.preview', ['nomorOrder' => $terminOne->nomor_order, 'kind' => 'lpj', 'termin' => 1])
                        : null,
                    'ppl_url_termin1' => ($lpjPpl?->ppl_document_path_termin1)
                        ? route('pkm.laporan.preview', ['nomorOrder' => $terminOne->nomor_order, 'kind' => 'ppl', 'termin' => 1])
                        : null,
                    'lpj_url_termin2' => (! $isWithoutWarranty && $lpjPpl?->lpj_document_path_termin2)
                        ? route('pkm.laporan.preview', ['nomorOrder' => $terminOne->nomor_order, 'kind' => 'lpj', 'termin' => 2])
                        : null,
                    'ppl_url_termin2' => (! $isWithoutWarranty && $lpjPpl?->ppl_document_path_termin2)
                        ? route('pkm.laporan.preview', ['nomorOrder' => $terminOne->nomor_order, 'kind' => 'ppl', 'termin' => 2])
                        : null,
                    'total_biaya' => (float) ($terminOne?->total_aktual_biaya ?? 0),
                    'paid_percent' => $paidPercent,
                    'paid_amount' => $paidAmount,
                    'garansi_start' => $garansi?->start_date,
                    'garansi_end' => $garansi?->end_date,
                    'garansi_months' => $garansi?->garansi_months,
                    'is_without_warranty' => $isWithoutWarranty,
                    'is_complete' => $isComplete,
                ];
            })
            ->withQueryString();

        return view('dashboards.pkm', [
            'pageTitle' => 'Dokumen',
            'pageDescription' => 'Ringkasan compact dokumen pekerjaan, LPJ/PPL, pembayaran, dan garansi.',
            'documentRows' => $rows,
            'documentSearch' => $search,
            'documentStatus' => $status,
        ]);
    }

    public function previewLpjPpl(string $nomorOrder, string $kind, int $termin): BinaryFileResponse
    {
        abort_unless(in_array($kind, ['lpj', 'ppl'], true), Response::HTTP_NOT_FOUND);
        abort_unless(in_array($termin, [1, 2], true), Response::HTTP_NOT_FOUND);

        $lhppBast = LhppBast::query()
            ->with('lpjPpl')
            ->where('termin_type', 'termin_1')
            ->where('nomor_order', $nomorOrder)
            ->firstOrFail();
        abort_unless($lhppBast->order && $this->documentQueryService->isEligibleOrder($lhppBast->order), Response::HTTP_NOT_FOUND);

        $lpjPpl = $lhppBast->lpjPpl;

        abort_if(! $lpjPpl, Response::HTTP_NOT_FOUND, 'Dokumen LPJ/PPL tidak ditemukan.');

        $path = match ([$kind, $termin]) {
            ['lpj', 1] => $lpjPpl->lpj_document_path_termin1,
            ['ppl', 1] => $lpjPpl->ppl_document_path_termin1,
            ['lpj', 2] => $lpjPpl->lpj_document_path_termin2,
            ['ppl', 2] => $lpjPpl->ppl_document_path_termin2,
        };

        abort_if(blank($path), Response::HTTP_NOT_FOUND, 'Dokumen LPJ/PPL tidak ditemukan.');

        $absolutePath = storage_path('app/public/'.ltrim((string) $path, '/'));

        abort_unless(is_file($absolutePath), Response::HTTP_NOT_FOUND, 'File dokumen tidak ditemukan.');

        return response()->file($absolutePath);
    }

    public function mergedDocuments(Order $order): Response
    {
        abort_unless($this->documentQueryService->isEligibleOrder($order), Response::HTTP_NOT_FOUND);
        try {
            $order->loadMissing([
                'documents',
                'latestHpp.order',
                'latestHpp.outlineAgreement.unitWork.department',
                'latestHpp.creator',
                'latestHpp.purchaseOrder',
                'latestHpp.signatures.signer:id,name,inisial',
                'latestPurchaseOrder',
                'lhppBasts' => fn ($query) => $query
                    ->whereIn('termin_type', ['termin_1', 'termin_2'])
                    ->with([
                        'images',
                        'garansi',
                        'signatures.signer:id,name,inisial',
                        'parentLhppBast.images',
                        'hpp.order',
                        'hpp.outlineAgreement.unitWork.department',
                        'hpp.creator',
                        'hpp.signatures.signer:id,name,inisial',
                        'purchaseOrder',
                        'order.purchaseOrder',
                    ]),
            ]);

            $abnormalitas = $order->documents->first(
                fn ($document): bool => $document->jenis_dokumen === OrderDocumentType::Abnormalitas
            );
            $hpp = $order->latestHpp;
            $purchaseOrder = $order->latestPurchaseOrder;
            $terminOne = $order->lhppBasts->firstWhere('termin_type', 'termin_1');
            $terminTwo = $order->lhppBasts->firstWhere('termin_type', 'termin_2');

            $pdfCache = app(\App\Services\Pdf\GeneratedPdfCache::class);
            $hasAnyPart = false;
            $revisionParts = [1, $order->nomor_order, $order->nama_pekerjaan];

            $includeHpp = $hpp !== null;
            if ($includeHpp) {
                $this->assertSignedHppReadable($hpp);
                $hasAnyPart = true;
                $revisionParts[] = ['hpp', $pdfCache->hppRevision($hpp)];
            }

            $includeTerminOne = $terminOne?->approval_status === LhppBast::APPROVAL_APPROVED;
            $terminOneAttachmentPath = null;
            if ($includeTerminOne) {
                $hasAnyPart = true;
                $terminOneSigned = $this->resolveSignedBastMergeSource($terminOne);
                if ($terminOneSigned === null) {
                    $terminOneAttachmentPath = $this->bastPdfAttachmentService->pdfPath($terminOne);
                }
                $revisionParts[] = [
                    't1',
                    $pdfCache->bastSingleRevision($terminOne),
                    $pdfCache->fileRevision($terminOneAttachmentPath),
                ];
            }

            $includeTerminTwo = $terminTwo?->approval_status === LhppBast::APPROVAL_APPROVED;
            $terminTwoAttachmentPath = null;
            if ($includeTerminTwo) {
                $hasAnyPart = true;
                $terminTwoSigned = $this->resolveSignedBastMergeSource($terminTwo);
                if ($terminTwoSigned === null) {
                    $terminTwoAttachmentPath = $this->bastPdfAttachmentService->pdfPath($terminTwo);
                }
                $revisionParts[] = [
                    't2',
                    $pdfCache->bastSingleRevision($terminTwo),
                    $pdfCache->fileRevision($terminTwoAttachmentPath),
                ];
            }

            $validAbnormalitasPath = null;
            if ($abnormalitas) {
                $abnormalitasPath = $this->documentService->absolutePath($abnormalitas);
                $abnormalitasMime = $this->documentService->mimeType($abnormalitas);

                if (
                    $abnormalitasPath
                    && is_file($abnormalitasPath)
                    && $this->isPdfPath($abnormalitasPath, $abnormalitasMime)
                ) {
                    $hasAnyPart = true;
                    $validAbnormalitasPath = $abnormalitasPath;
                    $revisionParts[] = ['abnormalitas', $pdfCache->fileRevision($validAbnormalitasPath)];
                }
            }

            $validPoPath = null;
            if (
                $purchaseOrder?->po_document_path
                && Storage::disk('public')->exists($purchaseOrder->po_document_path)
            ) {
                $poPath = Storage::disk('public')->path($purchaseOrder->po_document_path);
                $poMime = Storage::disk('public')->mimeType($purchaseOrder->po_document_path);

                if ($this->isPdfPath($poPath, $poMime)) {
                    $hasAnyPart = true;
                    $validPoPath = $poPath;
                    $revisionParts[] = ['po', $pdfCache->fileRevision($validPoPath)];
                }
            }

            abort_if(! $hasAnyPart, Response::HTTP_NOT_FOUND, 'Belum ada dokumen PDF yang tersedia.');

            $documentTitle = trim($order->nomor_order.' - '.$order->nama_pekerjaan);
            $filename = $order->nomor_order.'-'.$order->nama_pekerjaan.'.pdf';
            $bundleRevision = hash('sha256', serialize($revisionParts));
            $isFinal = ($hpp === null || $hpp->status === Hpp::STATUS_APPROVED)
                && ($includeTerminOne || $includeTerminTwo);

            return $pdfCache->inlineResponse(
                request(),
                'pkm-merged-documents',
                $bundleRevision,
                $filename,
                function () use (
                    $includeHpp,
                    $hpp,
                    $includeTerminOne,
                    $terminOne,
                    $terminOneAttachmentPath,
                    $includeTerminTwo,
                    $terminTwo,
                    $terminTwoAttachmentPath,
                    $validAbnormalitasPath,
                    $validPoPath,
                    $documentTitle,
                ): string {
                    $sources = [];

                    if ($includeHpp && $hpp) {
                        $sources[] = $this->hppMergeSource($hpp);
                    }

                    if ($includeTerminOne && $terminOne) {
                        array_push($sources, ...$this->bastFlatMergeSources($terminOne, $terminOneAttachmentPath));
                    }

                    if ($includeTerminTwo && $terminTwo) {
                        array_push($sources, ...$this->bastFlatMergeSources($terminTwo, $terminTwoAttachmentPath));
                    }

                    if ($validAbnormalitasPath !== null) {
                        $sources[] = ['type' => 'file', 'path' => $validAbnormalitasPath];
                    }

                    if ($validPoPath !== null) {
                        $sources[] = ['type' => 'file', 'path' => $validPoPath];
                    }

                    $mergedPdf = app(PdfMergeService::class)->mergeSources($sources, $documentTitle, [
                        'controller' => static::class,
                    ]);

                    abort_if($mergedPdf === '', Response::HTTP_INTERNAL_SERVER_ERROR, 'PDF gabungan tidak berhasil dibuat.');

                    return $mergedPdf;
                },
                isFinal: $isFinal,
                headers: $this->pdfInlineHeaders($filename),
            );
        } catch (Throwable $exception) {
            $statusCode = $exception instanceof HttpExceptionInterface
                ? $exception->getStatusCode()
                : Response::HTTP_INTERNAL_SERVER_ERROR;

            Log::error('Failed to merge PKM document report.', [
                'status_code' => $statusCode,
                'order_id' => $order->id,
                'nomor_order' => $order->nomor_order,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            abort($statusCode, $exception->getMessage());
        }
    }

    private function assertSignedHppReadable(Hpp $hpp): void
    {
        $finalDocumentSignature = $hpp->finalSignedDocumentSignature();

        if (! $finalDocumentSignature?->hasUploadedSignedDocument()) {
            return;
        }

        abort_unless(
            Storage::disk('public')->exists($finalDocumentSignature->signed_document_path),
            Response::HTTP_NOT_FOUND,
            'File HPP final tidak ditemukan.'
        );

        $path = Storage::disk('public')->path($finalDocumentSignature->signed_document_path);
        $mime = $finalDocumentSignature->signed_document_mime_type
            ?: Storage::disk('public')->mimeType($finalDocumentSignature->signed_document_path);
        $source = app(PdfMergeService::class)->fileToMergeSource($path, $mime);

        abort_if($source === null, Response::HTTP_UNPROCESSABLE_ENTITY, 'Dokumen HPP final harus berupa PDF.');
    }

    /**
     * @return array{type: string, path?: string, content?: string}
     */
    private function hppMergeSource(Hpp $hpp): array
    {
        $finalDocumentSignature = $hpp->finalSignedDocumentSignature();

        if ($finalDocumentSignature?->hasUploadedSignedDocument()) {
            abort_unless(
                Storage::disk('public')->exists($finalDocumentSignature->signed_document_path),
                Response::HTTP_NOT_FOUND,
                'File HPP final tidak ditemukan.'
            );

            $path = Storage::disk('public')->path($finalDocumentSignature->signed_document_path);
            $mime = $finalDocumentSignature->signed_document_mime_type
                ?: Storage::disk('public')->mimeType($finalDocumentSignature->signed_document_path);
            $source = app(PdfMergeService::class)->fileToMergeSource($path, $mime);

            abort_if($source === null, Response::HTTP_UNPROCESSABLE_ENTITY, 'Dokumen HPP final harus berupa PDF.');

            return $source;
        }

        $pdfCache = app(\App\Services\Pdf\GeneratedPdfCache::class);
        $content = $pdfCache->rememberBinary(
            'hpp-single',
            $pdfCache->hppRevision($hpp),
            fn (): string => Pdf::loadView('admin.hpp.hpppdf', ['hpp' => $hpp])->setPaper('a4', 'landscape')->output(),
            isFinal: $hpp->status === Hpp::STATUS_APPROVED,
        );

        return ['type' => 'string', 'content' => $content];
    }

    /**
     * @return array{type: string, path?: string, content?: string}|null
     */
    private function resolveSignedBastMergeSource(LhppBast $lhpp): ?array
    {
        $finalDocumentSignature = $lhpp->finalSignedDocumentSignature();

        if (! $finalDocumentSignature?->hasUploadedSignedDocument()) {
            return null;
        }

        abort_unless(
            Storage::disk('public')->exists($finalDocumentSignature->signed_document_path),
            Response::HTTP_NOT_FOUND,
            'File BAST final tidak ditemukan.'
        );

        $path = Storage::disk('public')->path($finalDocumentSignature->signed_document_path);
        $mime = $finalDocumentSignature->signed_document_mime_type
            ?: Storage::disk('public')->mimeType($finalDocumentSignature->signed_document_path);
        $source = app(PdfMergeService::class)->fileToMergeSource($path, $mime);

        abort_if($source === null, Response::HTTP_UNPROCESSABLE_ENTITY, 'Dokumen BAST final harus berupa PDF.');

        return $source;
    }

    /**
     * @return list<array{type: string, path?: string, content?: string}>
     */
    private function bastFlatMergeSources(LhppBast $lhpp, ?string $validatedAttachmentPath = null): array
    {
        $signedSource = $this->resolveSignedBastMergeSource($lhpp);
        if ($signedSource !== null) {
            return [$signedSource];
        }

        $pdfCache = app(\App\Services\Pdf\GeneratedPdfCache::class);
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
        $attachmentPath = $validatedAttachmentPath ?? $this->bastPdfAttachmentService->pdfPath($lhpp);

        if ($attachmentPath !== null) {
            $sources[] = ['type' => 'file', 'path' => $attachmentPath];
        }

        return $sources;
    }

    private function isPdfPath(string $path, ?string $mimeType): bool
    {
        return str_contains(strtolower((string) $mimeType), 'pdf')
            || strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf';
    }

    /**
     * @return array<string, string>
     */
    private function pdfInlineHeaders(string $filename): array
    {
        $safeFilename = preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) ?: 'dokumen-pekerjaan.pdf';

        return [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('inline; filename="%s"', trim($safeFilename, '-')),
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ];
    }
}
