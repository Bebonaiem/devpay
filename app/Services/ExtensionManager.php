<?php

namespace App\Services;

use App\Classes\Extension\Extension;
use App\Models\Extension as ExtensionModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Discovers "other" extensions from extensions/Others/.
 *
 * Each extension is a folder with config.json (slug, name, version,
 * author, class, fields[]) + a class extending
 * App\Classes\Extension\Extension. Enabled extensions are booted on
 * every request (AppServiceProvider) so they can register routes
 * and event listeners.
 */
class ExtensionManager
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function all(): Collection
    {
        $out = collect();
        $base = base_path('extensions/Others');

        if (! is_dir($base)) {
            return $out;
        }

        foreach (glob($base.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $meta = $this->metaFor($dir);

            if ($meta) {
                $out->push($meta);
            }
        }

        return $out->sortBy('name')->values();
    }

    /** @return array<string, mixed>|null */
    public function metaFor(string $dir): ?array
    {
        $file = $dir.'/config.json';

        if (! is_file($file)) {
            return null;
        }

        $json = json_decode((string) file_get_contents($file), true);

        if (! is_array($json) || empty($json['slug']) || empty($json['class'])) {
            return null;
        }

        if (! preg_match('/^[a-z0-9_-]+$/i', (string) $json['slug'])) {
            return null;
        }

        $slug = strtolower((string) $json['slug']);
        $row = ExtensionModel::query()->where('extension', $slug)->first();

        return [
            'slug' => $slug,
            'name' => (string) ($json['name'] ?? $slug),
            'version' => (string) ($json['version'] ?? '1.0.0'),
            'author' => (string) ($json['author'] ?? ''),
            'class' => (string) $json['class'],
            'fields' => $json['fields'] ?? [],
            'enabled' => $row ? (bool) $row->enabled : false,
            'row_id' => $row?->id,
            'dir' => $dir,
        ];
    }

    public function find(string $slug): ?Extension
    {
        $meta = $this->all()->firstWhere('slug', strtolower($slug));

        if (! $meta) {
            return null;
        }

        $class = $meta['class'];

        if (! class_exists($class)) {
            $file = $meta['dir'].'/'.class_basename($class).'.php';

            if (is_file($file)) {
                require_once $file;
            }
        }

        if (! class_exists($class)) {
            return null;
        }

        $row = ExtensionModel::query()->where('extension', $meta['slug'])->first();
        $instance = new $class($row->settings ?? [], $meta['slug']);

        return $instance instanceof Extension ? $instance : null;
    }

    /**
     * Boot every enabled extension. Failures are logged, never fatal:
     * a broken third-party extension must not take the store down.
     */
    public function bootEnabled(): void
    {
        try {
            $enabled = ExtensionModel::query()->where('enabled', true)->pluck('extension')->all();
        } catch (\Throwable) {
            return; // Table missing (fresh migrate) — nothing to boot yet.
        }

        foreach ($enabled as $slug) {
            try {
                $this->find($slug)?->boot();
            } catch (\Throwable $e) {
                Log::error('Extension boot failed', ['extension' => $slug, 'error' => $e->getMessage()]);
            }
        }
    }
}
