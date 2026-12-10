<?php

namespace App\Services\Pkm;

use App\Models\LhppBast;
use App\Models\LhppBastSignature;
use App\Services\Approvals\ApprovalPreviewFiles;
use App\Support\PdfMergeService;
use App\Support\SignatureImageStorage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class BastApprovalPdfPreview
{
    public function __construct(
        private readonly BastPdfAttachmentService $attachments,
        private readonly PdfMergeService $merger,
        private readonly ApprovalPreviewFiles $files,
    ) {}

    public function response(Request $request, LhppBast $bast): Response
    {
        $bast->loadMissing([
            'images',
            'garansi',
            'signatures',
            'purchaseOrder:id,order_id,purchase_order_number',
            'order.purchaseOrder:id,order_id,purchase_order_number',
        ]);

        $finalDocumentSignature = $bast->finalSignedDocumentSignature();

        if ($finalDocumentSignature?->hasUploadedSignedDocument()) {
            return $this->uploadedResponse($request, $finalDocumentSignature);
        }

        if ($bast->termin_type === 'termin_2') {
            $bast->loadMissing('parentLhppBast.images');
        }

        $filename = sprintf(
            'bast-%s-%s.pdf',
            $bast->termin_type === 'termin_2' ? 'termin-2' : 'termin-1',
            $bast->nomor_order,
        );
        return $this->files->cached($request, $this->revision($bast), $filename, fn () => $this->render($bast), bast: true);
    }

    public function uploadedResponse(Request $request, LhppBastSignature $signature): Response
    {
        $disk = Storage::disk('public');
        abort_unless($disk->exists($signature->signed_document_path), 404);

        return $this->files->fileResponse(
            $request,
            $disk->path($signature->signed_document_path),
            $signature->signed_document_original_name ?: basename($signature->signed_document_path),
            $signature->signed_document_mime_type
                ?: ($disk->mimeType($signature->signed_document_path) ?: 'application/octet-stream'),
        );
    }

    private function render(LhppBast $bast): string
    {
        $pdf = Pdf::loadView('pkm.lhpp.pdf', [
            'lhpp' => $bast,
            'materialItems' => collect($bast->material_items ?? []),
            'serviceItems' => collect($bast->service_items ?? []),
        ])->setPaper('a4', 'portrait')->output();
        $attachmentPath = $this->attachments->pdfPath($bast);

        return $attachmentPath === null
            ? $pdf
            : $this->merger->mergeSources([
                ['type' => 'string', 'content' => $pdf],
                ['type' => 'file', 'path' => $attachmentPath],
            ], context: ['lhpp_bast_id' => $bast->getKey()]);
    }

    private function revision(LhppBast $bast): string
    {
        $public = Storage::disk('public');
        $images = $bast->termin_type === 'termin_2' && $bast->parentLhppBast
            ? $bast->parentLhppBast->images->concat($bast->images)
            : $bast->images;
        $attributes = Arr::except($bast->getAttributes(), ['updated_at']);

        return hash('sha256', serialize([
            // Bump when changing how the PDF is generated outside the Blade template.
            1,
            sha1_file(resource_path('views/pkm/lhpp/pdf.blade.php')),
            app()->getLocale(),
            config('app.timezone'),
            $attributes,
            $bast->garansi?->garansi_months,
            $bast->order?->purchaseOrder?->purchase_order_number,
            $bast->purchaseOrder?->purchase_order_number,
            $bast->signatures->map(fn (LhppBastSignature $signature) => [
                Arr::except($signature->getAttributes(), ['token', 'token_hash', 'token_expires_at', 'opened_at', 'updated_at']),
                $this->files->fileRevision($signature->isSigned() ? SignatureImageStorage::imageSource($signature->signature_data) : null),
            ])->all(),
            $images->map(fn ($image) => [
                $image->getAttributes(),
                $this->imageRevision((string) $image->file_path),
            ])->all(),
            $this->files->fileRevision($bast->attachment_pdf_path ? $public->path(ltrim($bast->attachment_pdf_path, '/')) : null),
        ]));
    }

    private function imageRevision(string $path): ?array
    {
        $relativePath = ltrim($path, '/');

        return $this->files->fileRevision($path)
            ?? $this->files->fileRevision(storage_path('app/public/'.$relativePath))
            ?? $this->files->fileRevision(public_path('storage/'.$relativePath))
            ?? $this->files->fileRevision(public_path($relativePath));
    }
}
