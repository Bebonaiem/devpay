<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Discovers storefront themes from the themes/ folder.
 * Admin picks the active one at Admin → Appearance → Themes.
 */
class ThemeService
{
    public const FALLBACK = 'default';

    /** @return Collection<int, array{slug: string, name: string, version: string, author: string, rtl: bool, active: bool, dir: string, screenshot: string|null}> */
    public function all(): Collection
    {
        $out = collect();
        $base = base_path('themes');

        if (! is_dir($base)) {
            return $out;
        }

        foreach (glob($base.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $meta = $this->metaFor(basename($dir));

            if ($meta) {
                $out->push($meta);
            }
        }

        return $out->sortBy('name')->values();
    }

    /** @return array{slug: string, name: string, version: string, author: string, rtl: bool, active: bool, dir: string, screenshot: string|null}|null */
    public function metaFor(string $slug): ?array
    {
        if (! preg_match('/^[a-z0-9_-]+$/i', $slug)) {
            return null;
        }

        $dir = base_path('themes/'.$slug);
        $file = $dir.'/theme.json';

        if (! is_file($file)) {
            return null;
        }

        $json = json_decode((string) file_get_contents($file), true);

        if (! is_array($json)) {
            return null;
        }

        $shot = null;
        foreach (['screenshot.png', 'screenshot.jpg'] as $img) {
            if (is_file($dir.'/'.$img)) {
                $shot = $img;
                break;
            }
        }

        return [
            'slug' => strtolower($slug),
            'name' => (string) ($json['name'] ?? $slug),
            'version' => (string) ($json['version'] ?? '1.0.0'),
            'author' => (string) ($json['author'] ?? ''),
            'rtl' => (bool) ($json['rtl_support'] ?? true),
            'active' => $this->active() === strtolower($slug),
            'dir' => $dir,
            'screenshot' => $shot,
        ];
    }

    public function active(): string
    {
        $slug = (string) Setting::get('theme.active', self::FALLBACK);

        if (! preg_match('/^[a-z0-9_-]+$/i', $slug) || ! is_dir(base_path('themes/'.$slug))) {
            return self::FALLBACK;
        }

        return strtolower($slug);
    }

    public function activate(string $slug): bool
    {
        if (! $this->metaFor($slug)) {
            return false;
        }

        Setting::set('theme.active', strtolower($slug));

        return true;
    }

    public function asset(string $path): string
    {
        $url = route('theme.asset', ['slug' => $this->active(), 'path' => ltrim($path, '/')]);

        // Cache-busting: browsers fetch the new CSS the moment the file changes.
        foreach ([$this->active(), self::FALLBACK] as $candidate) {
            $file = base_path("themes/{$candidate}/assets/".ltrim($path, '/'));

            if (is_file($file)) {
                return $url.'?v='.filemtime($file);
            }
        }

        return $url;
    }
}
