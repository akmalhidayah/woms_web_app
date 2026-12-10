<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class DocumentationImageStorage
{
    public const DEFAULT_MAX_DIMENSION = 1600;

    public const DEFAULT_JPEG_QUALITY = 82;

    /**
     * Images already within max dimensions and under this byte threshold are stored as-is
     * to avoid unnecessary recompression of small photos or synthetic test fixtures.
     */
    private const PASSTHROUGH_MAX_BYTES = 358_400; // 350 KB

    /**
     * Store an uploaded documentation photo (resizing/compressing oversized raster images via GD)
     * while passing non-image files (such as PDF attachments) or already-compact images through untouched.
     *
     * @return array{path: string, mime_type: string, size: int}
     */
    public static function store(
        UploadedFile $file,
        string $directory,
        string $disk = 'public',
        int $maxDimension = self::DEFAULT_MAX_DIMENSION,
        int $jpegQuality = self::DEFAULT_JPEG_QUALITY,
    ): array {
        $directory = trim($directory, '/');
        $originalMime = (string) ($file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream');
        $originalSize = (int) ($file->getSize() ?: 0);

        if (! self::isSupportedRasterCandidate($file, $originalMime)) {
            return self::storeOriginal($file, $directory, $disk, $originalMime, $originalSize);
        }

        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
            return self::storeOriginal($file, $directory, $disk, $originalMime, $originalSize);
        }

        $optimized = self::optimizeRasterFile($realPath, $maxDimension, $jpegQuality);
        if ($optimized === null) {
            return self::storeOriginal($file, $directory, $disk, $originalMime, $originalSize);
        }

        $path = $directory.'/'.Str::uuid().'.jpg';
        if (! Storage::disk($disk)->put($path, $optimized)) {
            throw new RuntimeException('Gagal menyimpan foto dokumentasi yang telah dikompresi.');
        }

        return [
            'path' => $path,
            'mime_type' => 'image/jpeg',
            'size' => strlen($optimized),
        ];
    }

    private static function isSupportedRasterCandidate(UploadedFile $file, string $mimeType): bool
    {
        $lowerMime = strtolower($mimeType);
        if (str_contains($lowerMime, 'pdf')) {
            return false;
        }

        $extension = strtolower((string) ($file->getClientOriginalExtension() ?: $file->extension()));
        if ($extension === 'pdf') {
            return false;
        }

        return str_starts_with($lowerMime, 'image/')
            || in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true);
    }

    private static function optimizeRasterFile(string $realPath, int $maxDimension, int $jpegQuality): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            return null;
        }

        $rawSize = (int) @filesize($realPath);
        if ($rawSize <= 0) {
            return null;
        }

        $info = @getimagesize($realPath);
        if (
            ! is_array($info)
            || ($info[0] ?? 0) < 1
            || ($info[1] ?? 0) < 1
            || ! in_array($info[2] ?? null, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
        ) {
            return null;
        }

        [$width, $height, $imageType] = $info;
        $orientation = $imageType === IMAGETYPE_JPEG ? self::readExifOrientation($realPath) : 1;
        $needsRotation = in_array($orientation, [3, 6, 8], true);

        if (
            ! $needsRotation
            && $width <= $maxDimension
            && $height <= $maxDimension
            && $rawSize <= self::PASSTHROUGH_MAX_BYTES
        ) {
            return null;
        }

        // Guard against extreme pixel bombs on 2 GB RAM shared hosting (~24 MP ceiling for GD).
        if (($width * $height) > 25_000_000) {
            return null;
        }

        $binary = @file_get_contents($realPath);
        if (! is_string($binary) || $binary === '') {
            return null;
        }

        $source = @imagecreatefromstring($binary);
        unset($binary);

        if ($source === false) {
            return null;
        }

        try {
            if ($needsRotation && function_exists('imagerotate')) {
                $angle = match ($orientation) {
                    3 => 180,
                    6 => -90,
                    8 => 90,
                    default => 0,
                };
                if ($angle !== 0) {
                    $rotated = @imagerotate($source, $angle, 0);
                    if ($rotated !== false) {
                        imagedestroy($source);
                        $source = $rotated;
                    }
                }
            }

            $srcWidth = imagesx($source);
            $srcHeight = imagesy($source);
            $scale = min(1.0, $maxDimension / max(1, max($srcWidth, $srcHeight)));
            $targetWidth = max(1, (int) round($srcWidth * $scale));
            $targetHeight = max(1, (int) round($srcHeight * $scale));

            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
            if ($canvas === false) {
                return null;
            }

            try {
                $white = imagecolorallocate($canvas, 255, 255, 255);
                imagefill($canvas, 0, 0, $white);
                imagecopyresampled(
                    $canvas,
                    $source,
                    0,
                    0,
                    0,
                    0,
                    $targetWidth,
                    $targetHeight,
                    $srcWidth,
                    $srcHeight,
                );

                ob_start();
                $encoded = @imagejpeg($canvas, null, max(50, min(95, $jpegQuality)));
                $jpegBytes = (string) ob_get_clean();
            } finally {
                imagedestroy($canvas);
            }

            if (! $encoded || $jpegBytes === '') {
                return null;
            }

            // Never inflate file size if the original image was already smaller and needed no rotation/downscale.
            if (! $needsRotation && $scale >= 1.0 && strlen($jpegBytes) >= $rawSize) {
                return null;
            }

            return $jpegBytes;
        } catch (Throwable) {
            return null;
        } finally {
            imagedestroy($source);
        }
    }

    private static function readExifOrientation(string $path): int
    {
        if (! function_exists('exif_read_data')) {
            return 1;
        }

        try {
            $exif = @exif_read_data($path);

            return is_array($exif) && isset($exif['Orientation'])
                ? (int) $exif['Orientation']
                : 1;
        } catch (Throwable) {
            return 1;
        }
    }

    /**
     * @return array{path: string, mime_type: string, size: int}
     */
    private static function storeOriginal(
        UploadedFile $file,
        string $directory,
        string $disk,
        string $mimeType,
        int $size,
    ): array {
        $storedPath = $file->store($directory, $disk);
        if (! is_string($storedPath) || $storedPath === '') {
            throw new RuntimeException('Gagal menyimpan file dokumentasi.');
        }

        return [
            'path' => $storedPath,
            'mime_type' => $mimeType,
            'size' => $size,
        ];
    }
}
