<?php

namespace App\Services\Pkm;

use App\Models\LhppBast;
use App\Models\LhppBastSignature;
use App\Support\PdfMergeService;
use App\Support\SignatureImageStorage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class BastApprovalPdfPreview
{
    private const DIRECTORY = 'approval-pdf-previews/bast';

    public function __construct(
        private readonly BastPdfAttachmentService $attachments,
        private readonly PdfMergeService $merger,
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

        if ($bast->termin_type === 'termin_2') {
            $bast->loadMissing('parentLhppBast.images');
        }

        $filename = sprintf(
            'bast-%s-%s.pdf',
            $bast->termin_type === 'termin_2' ? 'termin-2' : 'termin-1',
            $bast->nomor_order,
        );
        $revision = $this->revision($bast);
        $path = Storage::disk('local')->path(self::DIRECTORY.'/'.now()->format('Ymd').'-'.$revision.'.pdf');

        if (is_file($path)) {
            return $this->fileResponse($request, $path, $filename);
        }

        try {
            File::ensureDirectoryExists(dirname($path), 0700, true);
            $lock = Cache::store('file')->lock('bast-approval-pdf:'.basename($path), 120);
            $lock->block(3);
        } catch (LockTimeoutException) {
            abort(503, 'Preview BAST sedang disiapkan.', ['Retry-After' => '5']);
        } catch (Throwable $exception) {
            report($exception);

            return $this->uncachedResponse($request, $filename, fn () => $this->render($bast));
        }

        try {
            clearstatcache(true, $path);
            if (is_file($path)) {
                return $this->fileResponse($request, $path, $filename);
            }

            // A Range request pinned by HEAD can only read the file it was given.
            $this->checkRevision($request, null);
            $output = $this->render($bast);

            try {
                $this->writePreview($path, $output);
            } catch (Throwable $exception) {
                report($exception);

                return $this->uncachedResponse($request, $filename, fn () => $output);
            }

            return $this->fileResponse($request, $path, $filename);
        } finally {
            try {
                $lock->release();
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    public function uploadedResponse(Request $request, LhppBastSignature $signature): Response
    {
        $disk = Storage::disk('public');
        abort_unless($disk->exists($signature->signed_document_path), 404);

        return $this->fileResponse(
            $request,
            $disk->path($signature->signed_document_path),
            $signature->signed_document_original_name ?: basename($signature->signed_document_path),
            $signature->signed_document_mime_type
                ?: ($disk->mimeType($signature->signed_document_path) ?: 'application/octet-stream'),
        );
    }

    public function prune(): void
    {
        // Keep today's files and yesterday's files available to in-flight downloads.
        $oldestDay = now()->subDay()->format('Ymd');
        $directory = Storage::disk('local')->path(self::DIRECTORY);

        foreach (glob($directory.'/*.pdf') ?: [] as $path) {
            if (preg_match('/^(\d{8})-[a-f0-9]{64}\.pdf$/D', basename($path), $parts) && $parts[1] < $oldestDay) {
                File::delete($path);
            }
        }
    }

    private function render(LhppBast $bast): string
    {
        $pdf = Pdf::loadView('pkm.lhpp.pdf', [
            'lhpp' => $bast,
            'materialItems' => collect($bast->material_items ?? []),
            'serviceItems' => collect($bast->service_items ?? []),
        ])->setPaper('a4', 'portrait')->output();
        $attachment = $this->attachments->pdfOutput($bast);

        return $attachment === null
            ? $pdf
            : $this->merger->merge([$pdf, $attachment], context: ['lhpp_bast_id' => $bast->getKey()]);
    }

    private function writePreview(string $path, string $contents): void
    {
        $temporary = tempnam(dirname($path), 'preview-');
        if ($temporary === false) {
            throw new RuntimeException('Could not create a private BAST preview file.');
        }

        try {
            if (file_put_contents($temporary, $contents) !== strlen($contents) || ! rename($temporary, $path)) {
                throw new RuntimeException('Could not save the complete BAST preview.');
            }
        } finally {
            if (is_file($temporary)) {
                File::delete($temporary);
            }
        }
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
                $this->fileRevision($signature->isSigned() ? SignatureImageStorage::imageSource($signature->signature_data) : null),
            ])->all(),
            $images->map(fn ($image) => [
                $image->getAttributes(),
                $this->imageRevision((string) $image->file_path),
            ])->all(),
            $this->fileRevision($bast->attachment_pdf_path ? $public->path(ltrim($bast->attachment_pdf_path, '/')) : null),
        ]));
    }

    private function imageRevision(string $path): ?array
    {
        $relativePath = ltrim($path, '/');

        return $this->fileRevision($path)
            ?? $this->fileRevision(storage_path('app/public/'.$relativePath))
            ?? $this->fileRevision(public_path('storage/'.$relativePath))
            ?? $this->fileRevision(public_path($relativePath));
    }

    private function fileRevision(?string $path): ?array
    {
        if (! $path || str_starts_with($path, 'data:') || ! is_file($path)) {
            return null;
        }

        $stat = @stat($path);

        return $stat === false ? null : [$stat['ino'], $stat['size'], $stat['mtime'], $stat['ctime']];
    }

    private function fileResponse(Request $request, string $path, string $filename, string $type = 'application/pdf'): Response
    {
        clearstatcache(true, $path);
        $etag = hash('sha256', serialize([$path, $this->fileRevision($path)]));
        $this->checkRevision($request, '"'.$etag.'"');

        return response()->file($path, $this->headers($filename, $type))->setPrivate()->setEtag($etag);
    }

    private function uncachedResponse(Request $request, string $filename, callable $render): Response
    {
        $this->checkRevision($request, null);

        return response($request->isMethod('HEAD') ? '' : $render(), 200, $this->headers($filename));
    }

    private function checkRevision(Request $request, ?string $etag): void
    {
        $expected = $request->header('If-Match');

        abort_if(
            $expected !== null && $expected !== '*' && ! in_array($etag, array_map('trim', explode(',', $expected)), true),
            412,
            'Dokumen BAST sudah berubah. Muat ulang preview.',
        );
    }

    private function headers(string $filename, string $type = 'application/pdf'): array
    {
        return [
            'Content-Type' => $type,
            'Content-Disposition' => sprintf('inline; filename="%s"', str_replace(['"', "\r", "\n"], '', $filename)),
            'Cache-Control' => 'private, no-store, max-age=0',
        ];
    }
}
