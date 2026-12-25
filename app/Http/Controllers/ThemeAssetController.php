<?php

namespace App\Http\Controllers;

use App\Services\ThemeService;
use Illuminate\Http\Request;

/**
 * Serves theme assets (css/js/images) straight from themes/{slug}/assets/.
 * No symlink or build step needed — a new theme folder works immediately.
 */
class ThemeAssetController extends Controller
{
    public function show(Request $request, ThemeService $themes, string $slug, string $path)
    {
        if (! preg_match('/^[a-z0-9_-]+$/i', $slug) || str_contains($path, '..') || str_contains($path, "\0")) {
            abort(404);
        }

        $allowed = [
            'css' => 'text/css; charset=utf-8',
            'js' => 'application/javascript; charset=utf-8',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
            'webp' => 'image/webp',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf' => 'font/ttf',
            'ico' => 'image/x-icon',
        ];
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        abort_unless(isset($allowed[$ext]), 404);

        // Active theme first, then the default theme as fallback.
        foreach (array_unique([$slug, ThemeService::FALLBACK]) as $candidate) {
            if (! preg_match('/^[a-z0-9_-]+$/i', $candidate)) {
                continue;
            }

            $base = realpath(base_path('themes/'.$candidate.'/assets'));

            if (! $base) {
                continue;
            }

            $file = $base.'/'.ltrim(str_replace('\\', '/', $path), '/');
            $real = realpath($file);

            if ($real && str_starts_with($real, $base.DIRECTORY_SEPARATOR) && is_file($real)) {
                // Explicit MIME: content-sniffing would report text/plain and
                // browsers refuse to apply stylesheets with the wrong type.
                // ThemeService::asset() versions URLs with ?v=<mtime>, so
                // versioned assets can be cached immutably for a year;
                // unversioned requests stay fresh for an hour.
                $headers = [
                    'Content-Type' => $allowed[$ext],
                    'Cache-Control' => $request->query('v') !== null
                        ? 'public, max-age=31536000, immutable'
                        : 'public, max-age=3600',
                ];

                if ($ext === 'svg') {
                    $headers['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'";
                    $headers['X-Content-Type-Options'] = 'nosniff';
                }

                return response()->file($real, $headers);
            }
        }

        abort(404);
    }
}
