<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

class PdfMergeService
{
    private static bool $systemToolResolved = false;

    /**
     * @var array{binary: string, type: string}|null
     */
    private static ?array $resolvedSystemTool = null;

    /**
     * @param  array<int, string|null>  $pdfOutputs
     * @param  array<string, mixed>  $context
     */
    public function merge(array $pdfOutputs, string $title = '', array $context = []): string
    {
        return $this->mergeSources($pdfOutputs, $title, $context);
    }

    /**
     * Merge a list of in-memory PDF strings and/or existing PDF file paths on disk.
     *
     * @param  array<int, string|array{type: string, content?: string|null, path?: string|null}|null>  $sources
     * @param  array<string, mixed>  $context
     */
    public function mergeSources(array $sources, string $title = '', array $context = []): string
    {
        $normalizedSources = [];

        foreach ($sources as $source) {
            if (is_string($source)) {
                if (trim($source) !== '') {
                    $normalizedSources[] = ['type' => 'string', 'content' => $source];
                }

                continue;
            }

            if (! is_array($source)) {
                continue;
            }

            if (($source['type'] ?? null) === 'file') {
                $path = (string) ($source['path'] ?? '');
                if ($path !== '' && is_file($path) && (int) @filesize($path) > 0) {
                    $normalizedSources[] = ['type' => 'file', 'path' => $path];
                }

                continue;
            }

            if (($source['type'] ?? null) === 'string') {
                $content = (string) ($source['content'] ?? '');
                if (trim($content) !== '') {
                    $normalizedSources[] = ['type' => 'string', 'content' => $content];
                }
            }
        }

        if ($normalizedSources === []) {
            return '';
        }

        if (count($normalizedSources) === 1) {
            return $this->readSourceBytes($normalizedSources[0]);
        }

        try {
            $pdf = new Fpdi;
            if ($title !== '') {
                $pdf->SetTitle($title, true);
            }

            $compatibleSources = [];
            $hasIncompatibleSource = false;
            $hasStructuredIncompatiblePdf = false;
            $needsCleanRebuild = false;

            foreach ($normalizedSources as $source) {
                $pagesBeforeSource = $pdf->PageNo();

                try {
                    $this->appendSourceToFpdi($pdf, $source);
                    $compatibleSources[] = $source;
                } catch (Throwable $exception) {
                    $hasIncompatibleSource = true;

                    if ($pdf->PageNo() > $pagesBeforeSource) {
                        $needsCleanRebuild = true;
                    }

                    if ($this->looksLikeCompletePdf($source)) {
                        $hasStructuredIncompatiblePdf = true;
                    }

                    Log::warning('Skipping incompatible PDF during merge.', $context + [
                        'error' => $exception->getMessage(),
                    ]);
                }
            }

            if (! $hasIncompatibleSource) {
                return $pdf->Output('S');
            }

            if ($hasStructuredIncompatiblePdf) {
                $externalMerge = $this->mergeSourcesWithSystemTool($normalizedSources, $context);

                if ($externalMerge !== null) {
                    return $externalMerge;
                }
            }

            if ($compatibleSources === []) {
                return $this->readSourceBytes($normalizedSources[0]);
            }

            if (count($compatibleSources) === 1) {
                return $this->readSourceBytes($compatibleSources[0]);
            }

            if (! $needsCleanRebuild) {
                return $pdf->Output('S');
            }

            $cleanPdf = new Fpdi;
            if ($title !== '') {
                $cleanPdf->SetTitle($title, true);
            }

            foreach ($compatibleSources as $compatibleSource) {
                $this->appendSourceToFpdi($cleanPdf, $compatibleSource);
            }

            return $cleanPdf->Output('S');
        } catch (Throwable $exception) {
            Log::warning('PDF merge failed. Returning the first available document.', $context + [
                'pdf_count' => count($normalizedSources),
                'error' => $exception->getMessage(),
            ]);

            return $this->readSourceBytes($normalizedSources[0]);
        }
    }

    /**
     * Convert a file on disk (either PDF or PNG/JPEG signed image) into a merge source descriptor
     * without reading PDF bytes into memory ahead of time.
     *
     * @return array{type: string, path?: string, content?: string}|null
     */
    public function fileToMergeSource(string $absolutePath, ?string $mimeType = null): ?array
    {
        if (! is_file($absolutePath) || (int) @filesize($absolutePath) < 5) {
            return null;
        }

        $handle = @fopen($absolutePath, 'rb');
        if ($handle !== false) {
            $header = (string) fread($handle, 16);
            fclose($handle);

            if (str_starts_with(ltrim($header), '%PDF-')) {
                return ['type' => 'file', 'path' => $absolutePath];
            }
        }

        $converted = $this->fileToPdfOutput($absolutePath, $mimeType);

        return $converted !== null
            ? ['type' => 'string', 'content' => $converted]
            : null;
    }

    /**
     * @param  array{type: string, content?: string, path?: string}  $source
     */
    private function appendSourceToFpdi(Fpdi $pdf, array $source): void
    {
        $pageCount = $source['type'] === 'file'
            ? $pdf->setSourceFile((string) $source['path'])
            : $pdf->setSourceFile(StreamReader::createByString((string) $source['content']));

        for ($pageNumber = 1; $pageNumber <= $pageCount; $pageNumber++) {
            $templateId = $pdf->importPage($pageNumber);
            $size = $pdf->getTemplateSize($templateId);
            $orientation = ($size['width'] ?? 0) > ($size['height'] ?? 0) ? 'L' : 'P';

            $pdf->AddPage($orientation, [$size['width'], $size['height']]);
            $pdf->useTemplate($templateId);
        }
    }

    /**
     * @param  array{type: string, content?: string, path?: string}  $source
     */
    private function readSourceBytes(array $source): string
    {
        if ($source['type'] === 'file') {
            $contents = @file_get_contents((string) $source['path']);

            return is_string($contents) ? $contents : '';
        }

        return (string) ($source['content'] ?? '');
    }

    /**
     * @param  array{type: string, content?: string, path?: string}  $source
     */
    private function looksLikeCompletePdf(array $source): bool
    {
        if ($source['type'] === 'file') {
            $path = (string) $source['path'];
            $size = (int) @filesize($path);
            if ($size < 32) {
                return false;
            }

            $handle = @fopen($path, 'rb');
            if ($handle === false) {
                return false;
            }

            try {
                $head = (string) fread($handle, 32);
                fseek($handle, max(0, $size - 2048));
                $tail = (string) stream_get_contents($handle);

                return str_starts_with(ltrim($head), '%PDF-') && str_contains($tail, 'startxref');
            } finally {
                fclose($handle);
            }
        }

        $content = (string) ($source['content'] ?? '');
        if (strlen($content) < 32 || ! str_starts_with(ltrim(substr($content, 0, 32)), '%PDF-')) {
            return false;
        }

        return str_contains(substr($content, -2048), 'startxref');
    }

    /**
     * @param  list<array{type: string, content?: string, path?: string}>  $sources
     * @param  array<string, mixed>  $context
     */
    private function mergeSourcesWithSystemTool(array $sources, array $context): ?string
    {
        $tool = $this->resolveSystemTool();

        if ($tool === null) {
            return null;
        }

        $temporaryFiles = [];
        $inputFiles = [];
        $mergedFile = tempnam(sys_get_temp_dir(), 'woms-merged-');

        if ($mergedFile === false) {
            return null;
        }

        try {
            foreach ($sources as $source) {
                if ($source['type'] === 'file') {
                    $inputFiles[] = (string) $source['path'];

                    continue;
                }

                $temporaryFile = tempnam(sys_get_temp_dir(), 'woms-pdf-');
                if ($temporaryFile === false) {
                    return null;
                }

                file_put_contents($temporaryFile, (string) $source['content']);
                $temporaryFiles[] = $temporaryFile;
                $inputFiles[] = $temporaryFile;
            }

            $command = match ($tool['type']) {
                'qpdf' => array_merge([$tool['binary'], '--empty', '--pages'], $inputFiles, ['--', $mergedFile]),
                'pdfunite' => array_merge([$tool['binary']], $inputFiles, [$mergedFile]),
                default => array_merge([$tool['binary'], '-dBATCH', '-dNOPAUSE', '-q', '-sDEVICE=pdfwrite', '-sOutputFile='.$mergedFile], $inputFiles),
            };

            $process = new Process($command, null, null, null, 30);
            $process->run();

            if ($process->isSuccessful() && is_file($mergedFile) && filesize($mergedFile) > 0) {
                return file_get_contents($mergedFile) ?: null;
            }
        } catch (Throwable $exception) {
            Log::debug('PDF merge system tool failed.', $context + [
                'tool' => $tool['type'],
                'error' => $exception->getMessage(),
            ]);
        } finally {
            foreach ($temporaryFiles as $temporaryFile) {
                if (is_file($temporaryFile)) {
                    @unlink($temporaryFile);
                }
            }

            if (is_file($mergedFile)) {
                @unlink($mergedFile);
            }
        }

        return null;
    }

    /**
     * @return array{binary: string, type: string}|null
     */
    private function resolveSystemTool(): ?array
    {
        if (self::$systemToolResolved) {
            return self::$resolvedSystemTool;
        }

        self::$systemToolResolved = true;
        $finder = new ExecutableFinder;
        $candidates = [
            'qpdf' => 'qpdf',
            'pdfunite' => 'pdfunite',
            'gs' => 'gs',
        ];

        if (PHP_OS_FAMILY === 'Windows') {
            $candidates['gswin64c'] = 'gs';
        }

        foreach ($candidates as $executable => $type) {
            $found = $finder->find($executable);
            if (is_string($found) && $found !== '') {
                return self::$resolvedSystemTool = [
                    'binary' => $found,
                    'type' => $type,
                ];
            }
        }

        return self::$resolvedSystemTool = null;
    }

    /**
     * Read a stored PDF file or convert a supported raster image (PNG/JPEG) into single-page A4 PDF bytes.
     */
    public function fileToPdfOutput(string $absolutePath, ?string $mimeType = null): ?string
    {
        if (! is_file($absolutePath)) {
            return null;
        }

        $bytes = @file_get_contents($absolutePath);

        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        if (str_starts_with(ltrim($bytes), '%PDF-')) {
            return $bytes;
        }

        $dimensions = @getimagesize($absolutePath);

        if (
            $dimensions === false
            || ($dimensions[0] ?? 0) < 1
            || ($dimensions[1] ?? 0) < 1
            || ! in_array($dimensions[2] ?? null, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)
        ) {
            return null;
        }

        [$imageWidth, $imageHeight, $imageType] = $dimensions;
        $tempJpeg = null;

        try {
            $sourcePath = $absolutePath;
            $fpdfFormat = $imageType === IMAGETYPE_PNG ? 'PNG' : 'JPG';

            if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
                $gdImage = @imagecreatefromstring($bytes);

                if ($gdImage !== false) {
                    $canvas = imagecreatetruecolor($imageWidth, $imageHeight);

                    if ($canvas !== false) {
                        $white = imagecolorallocate($canvas, 255, 255, 255);
                        imagefill($canvas, 0, 0, $white);
                        imagecopy($canvas, $gdImage, 0, 0, 0, 0, $imageWidth, $imageHeight);

                        $candidateTemp = tempnam(sys_get_temp_dir(), 'woms-img-pdf-');

                        if ($candidateTemp !== false && @imagejpeg($canvas, $candidateTemp, 92)) {
                            $tempJpeg = $candidateTemp;
                            $sourcePath = $tempJpeg;
                            $fpdfFormat = 'JPG';
                        } elseif (is_string($candidateTemp) && is_file($candidateTemp)) {
                            @unlink($candidateTemp);
                        }

                        imagedestroy($canvas);
                    }

                    imagedestroy($gdImage);
                }
            }

            $marginMm = 10.0;
            $isLandscape = $imageWidth > $imageHeight;
            $pageWidth = $isLandscape ? 297.0 : 210.0;
            $pageHeight = $isLandscape ? 210.0 : 297.0;
            $maxWidth = $pageWidth - ($marginMm * 2);
            $maxHeight = $pageHeight - ($marginMm * 2);
            $scale = min($maxWidth / $imageWidth, $maxHeight / $imageHeight);
            $drawWidth = $imageWidth * $scale;
            $drawHeight = $imageHeight * $scale;

            $pdf = new Fpdi;
            $pdf->SetAutoPageBreak(false);
            $pdf->AddPage($isLandscape ? 'L' : 'P', 'A4');
            $pdf->Image(
                $sourcePath,
                ($pageWidth - $drawWidth) / 2,
                ($pageHeight - $drawHeight) / 2,
                $drawWidth,
                $drawHeight,
                $fpdfFormat,
            );

            return $pdf->Output('S');
        } catch (Throwable $exception) {
            Log::warning('Failed to convert signed image document into PDF.', [
                'mime_type' => $mimeType,
                'error' => $exception->getMessage(),
            ]);

            return null;
        } finally {
            if (is_string($tempJpeg) && is_file($tempJpeg)) {
                @unlink($tempJpeg);
            }
        }
    }
}
