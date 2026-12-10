<?php

namespace App\Services\Approvals;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ApprovalPreviewFiles
{
    private const DIRECTORY = 'approval-pdf-previews';

    public function viewResponse(Request $request, string $view, array $data, string $filename, string $orientation,
        array $attachments = [], ?callable $finish = null, array $options = []): Response
    {
        $html = view($view, $data)->render();
        // The rendered HTML includes the current signatures, labels, photos and nested Blade views.
        // Images referenced by local path and appended PDFs can also change independently.
        preg_match_all('~<img\\b[^>]*?\\ssrc="(/[^"]*)"~i', $html, $matches);
        $paths = array_merge(array_map('html_entity_decode', $matches[1]), $attachments);
        $files = [];
        foreach (array_unique($paths) as $path) {
            $files[$path] = $this->fileRevision($path);
        }

        $revision = hash('sha256', serialize([$view, $filename, $orientation, hash('sha256', $html), $files, $attachments, $options]));

        return $this->cached($request, $revision, $filename, function () use ($html, $orientation, $finish, $options) {
            $pdf = Pdf::loadHTML($html)->setPaper('a4', $orientation);
            foreach ($options as $key => $value) {
                $pdf->setOption($key, $value);
            }
            $output = $pdf->output();

            return $finish ? $finish($output) : $output;
        });
    }

    public function lazyViewResponse(
        Request $request,
        string $revision,
        string $view,
        callable $dataResolver,
        string $filename,
        string $orientation,
        ?callable $finish = null,
        array $options = [],
    ): Response {
        $compositeRevision = hash('sha256', serialize([$view, $filename, $orientation, $revision, $options]));

        return $this->cached($request, $compositeRevision, $filename, function () use ($view, $dataResolver, $orientation, $finish, $options): string {
            $pdf = Pdf::loadView($view, $dataResolver())->setPaper('a4', $orientation);
            foreach ($options as $key => $value) {
                $pdf->setOption($key, $value);
            }
            $output = $pdf->output();

            return $finish ? $finish($output) : $output;
        });
    }

    public function cached(Request $request, string $revision, string $filename, callable $render, bool $bast = false): Response
    {
        $path = Storage::disk('local')->path(self::DIRECTORY.($bast ? '/bast/' : '/').now()->format('Ymd').'-'.$revision.'.pdf');

        if (is_file($path)) {
            return $this->fileResponse($request, $path, $filename);
        }

        try {
            File::ensureDirectoryExists(dirname($path), 0700, true);
            $lock = Cache::lock('approval-pdf:'.basename($path), 120);
            $lock->block(3);
        } catch (LockTimeoutException) {
            abort(503, 'Dokumen sedang disiapkan.', ['Retry-After' => '5']);
        } catch (Throwable $exception) {
            report($exception);

            return $this->uncachedResponse($request, $filename, $render);
        }

        try {
            clearstatcache(true, $path);
            if (is_file($path)) {
                return $this->fileResponse($request, $path, $filename);
            }

            // A Range request pinned by HEAD can only read the file it was given.
            $this->checkRevision($request, null);
            $output = $render();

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

    public function prune(): void
    {
        // Keep today's files and yesterday's files available to in-flight downloads.
        $oldestDay = now()->subDay()->format('Ymd');
        $directory = Storage::disk('local')->path(self::DIRECTORY);

        foreach (array_merge(glob($directory.'/*.pdf') ?: [], glob($directory.'/bast/*.pdf') ?: []) as $path) {
            if (preg_match('/^(\d{8})-[a-f0-9]{64}\.pdf$/D', basename($path), $parts) && $parts[1] < $oldestDay) {
                File::delete($path);
            }
        }
    }

    private function writePreview(string $path, string $contents): void
    {
        $temporary = tempnam(dirname($path), 'preview-');
        if ($temporary === false) {
            throw new RuntimeException('Could not create a private approval preview file.');
        }

        try {
            if (file_put_contents($temporary, $contents) !== strlen($contents) || ! rename($temporary, $path)) {
                throw new RuntimeException('Could not save the complete approval preview.');
            }
        } finally {
            if (is_file($temporary)) {
                File::delete($temporary);
            }
        }
    }

    public function fileRevision(?string $path): ?array
    {
        if (! $path || str_starts_with($path, 'data:') || ! is_file($path)) {
            return null;
        }

        $stat = @stat($path);

        return $stat === false ? null : [$stat['ino'], $stat['size'], $stat['mtime'], $stat['ctime']];
    }

    public function fileResponse(Request $request, string $path, string $filename, string $type = 'application/pdf'): Response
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
            'Dokumen sudah berubah. Muat ulang preview.',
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
