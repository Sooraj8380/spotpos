<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PublicMedia
{
    /**
     * Resolve a public-disk media path to a browser-accessible URL that works
     * even when APP_URL is misconfigured or the public/storage symlink is missing.
     */
    public static function url(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        $normalized = self::normalizeRelativePath($path);
        if ($normalized === null) {
            return null;
        }

        // Always serve via Laravel's /media route using the active request base path so
        // images work even without a public/storage symlink, when Apache blocks symlinks,
        // or when APP_URL / ASSET_URL does not match the live domain or subfolder.
        $baseUrl = app()->runningInConsole() ? '' : rtrim(request()->getBaseUrl(), '/');

        return $baseUrl . '/media/' . $normalized;
    }

    /**
     * Serve a file from the public storage disk safely.
     */
    public static function response(string $path): BinaryFileResponse
    {
        $normalized = self::normalizeRelativePath($path);
        if ($normalized === null) {
            abort(404);
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($normalized)) {
            abort(404);
        }

        $extension = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
        $mimeMap = [
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'ico' => 'image/x-icon',
        ];

        $mimeType = $mimeMap[$extension] ?? ($disk->mimeType($normalized) ?: 'application/octet-stream');

        return response()->file($disk->path($normalized), [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    private static function normalizeRelativePath(string $path): ?string
    {
        $normalized = str_replace('\\', '/', ltrim($path, '/'));
        if (Str::startsWith($normalized, 'storage/')) {
            $normalized = substr($normalized, strlen('storage/'));
        }

        if ($normalized === '') {
            return null;
        }

        foreach (explode('/', $normalized) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_starts_with($segment, '.')) {
                return null;
            }
        }

        return $normalized;
    }
}
