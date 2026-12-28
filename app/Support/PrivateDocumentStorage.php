<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class PrivateDocumentStorage
{
    public const PRIMARY_DISK = 'local';

    public const FALLBACK_DISK = 'public';

    public static function normalizePath(?string $path): ?string
    {
        if (! is_string($path)) {
            return null;
        }

        $normalized = ltrim(trim($path), '/');

        if ($normalized === ''
            || str_starts_with($normalized, 'data:')
            || str_contains($normalized, '://')
            || str_contains($normalized, '..')) {
            return null;
        }

        return $normalized;
    }

    public static function put(string $path, string $contents): bool
    {
        $normalized = self::normalizePath($path);

        if ($normalized === null) {
            return false;
        }

        return Storage::disk(self::PRIMARY_DISK)->put($normalized, $contents);
    }

    public static function storeUploadedFile(UploadedFile $file, string $directory, string $filename): string|false
    {
        return $file->storeAs(trim($directory, '/'), $filename, self::PRIMARY_DISK);
    }

    public static function resolveDiskName(?string $path): ?string
    {
        $normalized = self::normalizePath($path);

        if ($normalized === null) {
            return null;
        }

        foreach ([self::PRIMARY_DISK, self::FALLBACK_DISK] as $diskName) {
            if (Storage::disk($diskName)->exists($normalized)) {
                return $diskName;
            }
        }

        return null;
    }

    public static function resolveDisk(?string $path): ?Filesystem
    {
        $diskName = self::resolveDiskName($path);

        return $diskName !== null ? Storage::disk($diskName) : null;
    }

    public static function exists(?string $path): bool
    {
        return self::resolveDiskName($path) !== null;
    }

    public static function path(?string $path): ?string
    {
        $normalized = self::normalizePath($path);

        if ($normalized === null) {
            return null;
        }

        $diskName = self::resolveDiskName($normalized);

        return $diskName !== null ? Storage::disk($diskName)->path($normalized) : null;
    }

    public static function get(?string $path): ?string
    {
        $normalized = self::normalizePath($path);

        if ($normalized === null) {
            return null;
        }

        $diskName = self::resolveDiskName($normalized);

        if ($diskName === null) {
            return null;
        }

        $contents = Storage::disk($diskName)->get($normalized);

        return is_string($contents) ? $contents : null;
    }

    public static function mimeType(?string $path): ?string
    {
        $normalized = self::normalizePath($path);

        if ($normalized === null) {
            return null;
        }

        $diskName = self::resolveDiskName($normalized);

        if ($diskName === null) {
            return null;
        }

        $mime = Storage::disk($diskName)->mimeType($normalized);

        return is_string($mime) && $mime !== '' ? $mime : null;
    }

    public static function delete(?string $path): bool
    {
        $normalized = self::normalizePath($path);

        if ($normalized === null) {
            return true;
        }

        $deletedAll = true;

        foreach ([self::PRIMARY_DISK, self::FALLBACK_DISK] as $diskName) {
            $disk = Storage::disk($diskName);

            if ($disk->exists($normalized) && ! $disk->delete($normalized)) {
                $deletedAll = false;
            }
        }

        return $deletedAll;
    }
}
