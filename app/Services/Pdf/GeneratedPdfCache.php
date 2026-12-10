<?php

namespace App\Services\Pdf;

use App\Models\Hpp;
use App\Models\HppSignature;
use App\Models\InitialWork;
use App\Models\InitialWorkSignature;
use App\Models\LhppBast;
use App\Models\LhppBastSignature;
use App\Models\Order;
use App\Models\OrderScopeOfWork;
use App\Models\QualityControlReport;
use App\Models\WorkshopHandover;
use App\Services\Approvals\ApprovalPreviewFiles;
use App\Support\SignatureImageStorage;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class GeneratedPdfCache
{
    private const DIRECTORY = 'generated-pdf-cache';

    /**
     * @var array<string, string>
     */
    private static array $templateHashes = [];

    public function __construct(
        private readonly ApprovalPreviewFiles $previewFiles,
    ) {}

    /**
     * Serve a cached or freshly rendered PDF inline response while preserving raw content access
     * and supporting lightweight ETag 304 checks before reading disk bytes.
     *
     * @param  callable(): string  $render
     * @param  array<string, string>  $headers
     */
    public function inlineResponse(
        Request $request,
        string $namespace,
        string $revision,
        string $filename,
        callable $render,
        bool $isFinal = false,
        array $headers = [],
    ): Response {
        $safeNamespace = preg_replace('/[^a-z0-9_-]/i', '-', $namespace) ?: 'default';
        $etag = '"pdf-'.$safeNamespace.'-'.$revision.'"';
        $path = $this->resolveStoragePath($safeNamespace, $revision, $isFinal);

        if (is_file($path) && (int) @filesize($path) > 0) {
            if ($this->matchesIfNoneMatch($request, $etag)) {
                return response('', Response::HTTP_NOT_MODIFIED, $this->mergeHeaders($filename, $etag, $headers));
            }

            $cachedBytes = @file_get_contents($path);
            if (is_string($cachedBytes) && $cachedBytes !== '') {
                return response($cachedBytes, Response::HTTP_OK, $this->mergeHeaders($filename, $etag, $headers));
            }
        }

        $binary = $this->rememberBinary($safeNamespace, $revision, $render, $isFinal);

        return response($binary, Response::HTTP_OK, $this->mergeHeaders($filename, $etag, $headers));
    }

    /**
     * Retrieve cached PDF bytes from private local storage or render once under a distributed lock.
     *
     * @param  callable(): string  $render
     */
    public function rememberBinary(
        string $namespace,
        string $revision,
        callable $render,
        bool $isFinal = false,
    ): string {
        $safeNamespace = preg_replace('/[^a-z0-9_-]/i', '-', $namespace) ?: 'default';
        $path = $this->resolveStoragePath($safeNamespace, $revision, $isFinal);

        if (is_file($path) && (int) @filesize($path) > 0) {
            $cached = @file_get_contents($path);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $lock = null;

        try {
            File::ensureDirectoryExists(dirname($path), 0700, true);
            $lock = Cache::lock('generated-pdf:'.$safeNamespace.':'.$revision, 120);
            $lock->block(5);
        } catch (LockTimeoutException) {
            if (is_file($path) && (int) @filesize($path) > 0) {
                $cached = @file_get_contents($path);
                if (is_string($cached) && $cached !== '') {
                    return $cached;
                }
            }

            return $render();
        } catch (Throwable $exception) {
            report($exception);

            return $render();
        }

        try {
            clearstatcache(true, $path);
            if (is_file($path) && (int) @filesize($path) > 0) {
                $cached = @file_get_contents($path);
                if (is_string($cached) && $cached !== '') {
                    return $cached;
                }
            }

            $output = $render();

            if ($output !== '') {
                try {
                    $this->writeAtomically($path, $output);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            return $output;
        } finally {
            if ($lock !== null) {
                try {
                    $lock->release();
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        }
    }

    public function prune(): void
    {
        $root = Storage::disk('local')->path(self::DIRECTORY);
        if (! is_dir($root)) {
            return;
        }

        $oldestTransientDay = now()->subDays(2)->format('Ymd');
        foreach (glob($root.'/transient/*/*.pdf') ?: [] as $path) {
            if (preg_match('/^(\d{8})-[a-f0-9]{64}\.pdf$/D', basename($path), $parts) && $parts[1] < $oldestTransientDay) {
                File::delete($path);
            }
        }

        $finalCutoff = now()->subDays(30)->getTimestamp();
        foreach (glob($root.'/final/*/*.pdf') ?: [] as $path) {
            $mtime = @filemtime($path);
            if (is_int($mtime) && $mtime < $finalCutoff) {
                File::delete($path);
            }
        }
    }

    public function templateHash(string $relativeViewPath): string
    {
        if (isset(self::$templateHashes[$relativeViewPath])) {
            return self::$templateHashes[$relativeViewPath];
        }

        $fullPath = resource_path($relativeViewPath);

        return self::$templateHashes[$relativeViewPath] = is_file($fullPath)
            ? ((string) sha1_file($fullPath))
            : 'missing';
    }

    public function fileRevision(?string $absolutePath): ?array
    {
        return $this->previewFiles->fileRevision($absolutePath);
    }

    /**
     * @param  list<string>  $exclude
     */
    public function modelFingerprint(?Model $model, array $exclude = ['token', 'token_hash', 'token_encrypted', 'opened_at']): ?array
    {
        if (! $model) {
            return null;
        }

        return [
            $model::class,
            $model->getKey(),
            Arr::except($model->getAttributes(), $exclude),
        ];
    }

    public function hppRevision(Hpp $hpp): string
    {
        $publicDisk = Storage::disk('public');
        $signatures = $hpp->relationLoaded('signatures') ? $hpp->signatures : $hpp->signatures()->with('signer:id,name,inisial')->get();

        return hash('sha256', serialize([
            1,
            $this->templateHash('views/admin/hpp/hpppdf.blade.php'),
            app()->getLocale(),
            config('app.timezone'),
            $this->modelFingerprint($hpp),
            $this->modelFingerprint($hpp->relationLoaded('order') ? $hpp->order : null),
            $this->modelFingerprint($hpp->relationLoaded('outlineAgreement') ? $hpp->outlineAgreement : null),
            $this->modelFingerprint($hpp->relationLoaded('outlineAgreement') ? $hpp->outlineAgreement?->unitWork : null),
            $this->modelFingerprint($hpp->relationLoaded('outlineAgreement') ? $hpp->outlineAgreement?->unitWork?->department : null),
            $this->modelFingerprint($hpp->relationLoaded('creator') ? $hpp->creator : null, ['password', 'remember_token']),
            $this->fileRevision(SignatureImageStorage::imageSource($hpp->tanda_tangan ?? null)),
            $signatures->map(fn (HppSignature $signature): array => [
                $this->modelFingerprint($signature),
                $signature->relationLoaded('signer') && $signature->signer
                    ? $signature->signer->only(['id', 'name', 'inisial'])
                    : null,
                $this->fileRevision($signature->isSigned() ? SignatureImageStorage::imageSource($signature->signature_data) : null),
                $this->fileRevision($signature->signed_document_path ? $publicDisk->path($signature->signed_document_path) : null),
            ])->all(),
        ]));
    }

    public function bastSingleRevision(LhppBast $bast): string
    {
        $publicDisk = Storage::disk('public');
        $images = $bast->termin_type === 'termin_2' && $bast->relationLoaded('parentLhppBast') && $bast->parentLhppBast
            ? collect($bast->parentLhppBast->images ?? [])->concat($bast->images ?? [])
            : collect($bast->images ?? []);
        $signatures = $bast->relationLoaded('signatures') ? $bast->signatures : $bast->signatures()->get();

        return hash('sha256', serialize([
            1,
            $this->templateHash('views/pkm/lhpp/pdf.blade.php'),
            app()->getLocale(),
            config('app.timezone'),
            $this->modelFingerprint($bast),
            $bast->relationLoaded('garansi') ? $bast->garansi?->garansi_months : null,
            $bast->relationLoaded('order') ? $bast->order?->purchaseOrder?->purchase_order_number : null,
            $bast->relationLoaded('purchaseOrder') ? $bast->purchaseOrder?->purchase_order_number : null,
            $signatures->map(fn (LhppBastSignature $signature): array => [
                $this->modelFingerprint($signature),
                $this->fileRevision($signature->isSigned() ? SignatureImageStorage::imageSource($signature->signature_data) : null),
                $this->fileRevision($signature->signed_document_path ? $publicDisk->path($signature->signed_document_path) : null),
            ])->all(),
            $images->map(fn ($image): array => [
                is_object($image) && method_exists($image, 'getAttributes') ? $image->getAttributes() : (array) $image,
                $this->publicImageRevision((string) ($image->file_path ?? '')),
            ])->all(),
        ]));
    }

    public function scopeOfWorkRevision(
        Order $order,
        OrderScopeOfWork $scopeOfWork,
        ?string $signaturePath,
        string $creatorName,
        string $creatorUnitLabel,
    ): string {
        return hash('sha256', serialize([
            1,
            $this->templateHash('views/admin/orders/scope-of-work-pdf.blade.php'),
            $this->modelFingerprint($order),
            $this->modelFingerprint($scopeOfWork),
            $creatorName,
            $creatorUnitLabel,
            $this->fileRevision($signaturePath),
        ]));
    }

    public function initialWorkRevision(Order $order, InitialWork $initialWork): string
    {
        $publicDisk = Storage::disk('public');
        $signatures = $initialWork->relationLoaded('signatures') ? $initialWork->signatures : $initialWork->signatures()->get();

        return hash('sha256', serialize([
            1,
            $this->templateHash('views/admin/orders/initial-work-pdf.blade.php'),
            app()->getLocale(),
            config('app.timezone'),
            $this->modelFingerprint($order),
            $this->modelFingerprint($initialWork),
            $this->modelFingerprint($initialWork->relationLoaded('unitWork') ? $initialWork->unitWork : null),
            $signatures->map(fn (InitialWorkSignature $signature): array => [
                $this->modelFingerprint($signature),
                $this->fileRevision(
                    $signature->isSigned() && $signature->signature_path
                        ? $publicDisk->path($signature->signature_path)
                        : null
                ),
            ])->all(),
        ]));
    }

    /**
     * @param  array<int, mixed>  $workPackages
     * @param  list<string>  $attachmentAbsolutePaths
     */
    public function qualityControlRevision(
        Order $order,
        QualityControlReport $report,
        array $workPackages,
        array $attachmentAbsolutePaths = [],
    ): string {
        $publicDisk = Storage::disk('public');
        $files = $report->relationLoaded('files') ? $report->files : $report->files()->get();
        $signatures = $report->relationLoaded('signatures') ? $report->signatures : $report->signatures()->get();
        $makerSig = is_array($report->payload['signature'] ?? null)
            ? (string) ($report->payload['signature']['signature_data'] ?? '')
            : '';

        return hash('sha256', serialize([
            1,
            $this->templateHash("views/admin/orders/workshop/quality-control/pdf/{$report->type}.blade.php"),
            $this->modelFingerprint($order),
            $this->modelFingerprint($report),
            $workPackages,
            $this->fileRevision($makerSig !== '' ? SignatureImageStorage::imageSource($makerSig) : null),
            $signatures->map(fn ($signature): array => [
                $this->modelFingerprint($signature),
                $this->fileRevision($signature->isSigned() ? SignatureImageStorage::imageSource((string) $signature->signature_data) : null),
            ])->all(),
            $files->map(fn ($file): array => [
                $this->modelFingerprint($file),
                $this->fileRevision($file->file_path ? $publicDisk->path($file->file_path) : null),
            ])->all(),
            array_map(fn (string $path): ?array => $this->fileRevision($path), $attachmentAbsolutePaths),
        ]));
    }

    /**
     * @param  list<string>  $photoSources
     * @param  iterable<int, mixed>  $workPackages
     */
    public function workshopHandoverRevision(
        WorkshopHandover $handover,
        array $photoSources,
        ?string $adminSignatureSource,
        ?string $userSignatureSource,
        iterable $workPackages,
    ): string {
        $packagesSummary = [];
        foreach ($workPackages as $package) {
            if ($package instanceof Model) {
                $packagesSummary[] = [
                    $this->modelFingerprint($package),
                    method_exists($package, 'relationLoaded') && $package->relationLoaded('assignments')
                        ? collect($package->assignments)->map(fn ($assignment) => $this->modelFingerprint($assignment))->all()
                        : null,
                ];
            } else {
                $packagesSummary[] = $package;
            }
        }

        return hash('sha256', serialize([
            1,
            $this->templateHash('views/admin/workshop-handover/pdf.blade.php'),
            $this->modelFingerprint($handover),
            array_map(fn (string $path): ?array => $this->fileRevision($path), $photoSources),
            $this->fileRevision($adminSignatureSource),
            $this->fileRevision($userSignatureSource),
            $packagesSummary,
        ]));
    }

    private function publicImageRevision(string $path): ?array
    {
        if ($path === '') {
            return null;
        }

        $relativePath = ltrim($path, '/');

        return $this->fileRevision($path)
            ?? $this->fileRevision(Storage::disk('public')->path($relativePath))
            ?? $this->fileRevision(storage_path('app/public/'.$relativePath))
            ?? $this->fileRevision(public_path('storage/'.$relativePath))
            ?? $this->fileRevision(public_path($relativePath));
    }

    private function resolveStoragePath(string $namespace, string $revision, bool $isFinal): string
    {
        $relative = $isFinal
            ? self::DIRECTORY.'/final/'.$namespace.'/'.$revision.'.pdf'
            : self::DIRECTORY.'/transient/'.$namespace.'/'.now()->format('Ymd').'-'.$revision.'.pdf';

        return Storage::disk('local')->path($relative);
    }

    private function writeAtomically(string $path, string $contents): void
    {
        File::ensureDirectoryExists(dirname($path), 0700, true);
        $temporary = tempnam(dirname($path), 'pdfcache-');
        if ($temporary === false) {
            throw new RuntimeException('Could not allocate temporary file for generated PDF cache.');
        }

        try {
            if (file_put_contents($temporary, $contents) !== strlen($contents) || ! rename($temporary, $path)) {
                throw new RuntimeException('Could not atomically write generated PDF cache.');
            }
        } finally {
            if (is_file($temporary)) {
                File::delete($temporary);
            }
        }
    }

    private function matchesIfNoneMatch(Request $request, string $etag): bool
    {
        $ifNoneMatch = $request->headers->get('If-None-Match');
        if (! is_string($ifNoneMatch) || trim($ifNoneMatch) === '') {
            return false;
        }

        foreach (array_map('trim', explode(',', $ifNoneMatch)) as $candidate) {
            if ($candidate === '*' || $candidate === $etag || $candidate === 'W/'.$etag) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string>  $extraHeaders
     * @return array<string, string>
     */
    private function mergeHeaders(string $filename, string $etag, array $extraHeaders): array
    {
        $safeFilename = str_replace(['"', "\r", "\n"], '', $filename);
        $defaults = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('inline; filename="%s"', $safeFilename),
            'Cache-Control' => 'private, no-cache, must-revalidate, max-age=0',
            'ETag' => $etag,
        ];

        return array_replace($defaults, $extraHeaders);
    }
}
