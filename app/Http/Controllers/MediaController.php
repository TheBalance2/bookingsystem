<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class MediaController extends Controller
{
    /**
     * Stream a stored public facility photo without requiring a public/storage symlink.
     */
    public function show(string $filename): Response
    {
        if (
            $filename === ''
            || str_contains($filename, "\0")
            || str_contains($filename, '..')
            || str_contains(rawurldecode($filename), '..')
            || preg_match('/^[A-Za-z0-9._-]+$/', $filename) !== 1
        ) {
            abort(404);
        }

        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $contentType = match ($extension) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => null,
        };

        if ($contentType === null) {
            abort(404);
        }

        $relativePath = 'facilities/' . $filename;
        $disk = Storage::disk('public');

        if (! $disk->exists($relativePath)) {
            abort(404);
        }

        $contents = $disk->get($relativePath);
        if ($contents === null) {
            abort(404);
        }

        return response($contents, 200, [
            'Content-Type' => $contentType,
            'Cache-Control' => 'public, max-age=31536000',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
