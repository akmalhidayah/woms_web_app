<?php

namespace App\Services\Pkm;

use App\Models\Hpp;
use App\Models\LhppBast;
use App\Services\Pdf\GeneratedPdfCache;
use App\Support\BastDisplayLabel;
use App\Support\PdfMergeService;
use App\Support\PrivateDocumentStorage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BastPdfBundleService
{
    public function __construct(
        private readonly BastPdfAttachmentService $bastPdfAttachmentService,
        private readonly GeneratedPdfCache $pdfCache,
        private readonly PdfMergeService $pdfMergeService,
    ) {}

    public function renderResponse(Request $request, LhppBast $lhpp, string $terminType): Response
    {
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

        $bundleRevision = hash('sha256', serialize([
            1,
            $this->pdfCache->bastSingleRevision($lhpp),
            $this->pdfCache->fileRevision($attachmentPath),
            $terminOne ? $this->pdfCache->bastSingleRevision($terminOne) : null,
            $this->pdfCache->fileRevision($terminOneAttachmentPath),
            $attachedHpp ? $this->pdfCache->hppRevision($attachedHpp) : null,
        ]));
        $isFinal = $lhpp->approval_status === LhppBast::APPROVAL_APPROVED
            && ($terminOne === null || $terminOne->approval_status === LhppBast::APPROVAL_APPROVED)
            && ($attachedHpp === null || $attachedHpp->status === Hpp::STATUS_APPROVED);

        return $this->pdfCache->inlineResponse(
            $request,
            'bast-bundle',
            $bundleRevision,
            $generatedFilename,
            function () use (
                $lhpp,
                $attachmentPath,
                $terminOne,
                $terminOneSignedSource,
                $terminOneAttachmentPath,
                $attachedHpp,
                $hppSignedSource,
            ): string {
                $bastPdf = $this->pdfCache->rememberBinary(
                    'bast-single',
                    $this->pdfCache->bastSingleRevision($lhpp),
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
                        $terminOnePdf = $this->pdfCache->rememberBinary(
                            'bast-single',
                            $this->pdfCache->bastSingleRevision($terminOne),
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
                        $hppPdf = $this->pdfCache->rememberBinary(
                            'hpp-single',
                            $this->pdfCache->hppRevision($attachedHpp),
                            fn (): string => Pdf::loadView('admin.hpp.hpppdf', [
                                'hpp' => $attachedHpp,
                            ])->setPaper('a4', 'landscape')->output(),
                            isFinal: $attachedHpp->status === Hpp::STATUS_APPROVED,
                        );
                        $sources[] = ['type' => 'string', 'content' => $hppPdf];
                    }
                }

                return count($sources) > 1
                    ? $this->pdfMergeService->mergeSources($sources, context: ['service' => static::class])
                    : $bastPdf;
            },
            isFinal: $isFinal,
            headers: $this->pdfInlineHeaders($generatedFilename),
        );
    }

    /**
     * @return array{type: string, path?: string, content?: string}|null
     */
    public function finalSignedMergeSource(Hpp|LhppBast $document): ?array
    {
        $finalDocumentSignature = $document->finalSignedDocumentSignature();

        if (! $finalDocumentSignature?->hasUploadedSignedDocument()) {
            return null;
        }

        $path = PrivateDocumentStorage::path($finalDocumentSignature->signed_document_path);

        if ($path === null) {
            return null;
        }

        $mime = $finalDocumentSignature->signed_document_mime_type
            ?: PrivateDocumentStorage::mimeType($finalDocumentSignature->signed_document_path);
        $source = $this->pdfMergeService->fileToMergeSource($path, $mime);

        abort_if(
            $source === null,
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'Dokumen final harus berupa PDF.'
        );

        return $source;
    }

    /**
     * @return array<string, string>
     */
    public function pdfInlineHeaders(string $filename): array
    {
        return [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('inline; filename="%s"', $filename),
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ];
    }
}
