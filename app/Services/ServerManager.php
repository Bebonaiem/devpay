<?php

namespace App\Services;

use App\Contracts\GameServer;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Discovers server integrations from the Servers/ folder.
 * Same convention as gateways: Servers/{Name}/config.json + Server.php.
 */
class ServerManager
{
    /** @return Collection<int, array{slug: string, name: string, version: string, author: string, class: string, enabled: bool, dir: string}> */
    public function all(): Collection
    {
        $out = collect();
        $base = base_path('Servers');

        if (! is_dir($base)) {
            return $out;
        }

        foreach (glob($base.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $file = $dir.'/config.json';

            if (! is_file($file)) {
                continue;
            }

            $json = json_decode((string) file_get_contents($file), true);

            if (! is_array($json) || empty($json['slug']) || empty($json['class'])) {
                continue;
            }

            if (! preg_match('/^[a-z0-9_-]+$/i', (string) $json['slug'])) {
                continue;
            }

            $slug = strtolower((string) $json['slug']);

            $out->push([
                'slug' => $slug,
                'name' => (string) ($json['name'] ?? $slug),
                'version' => (string) ($json['version'] ?? '1.0.0'),
                'author' => (string) ($json['author'] ?? ''),
                'class' => (string) $json['class'],
                'enabled' => Setting::get("server.{$slug}.enabled", '0') === '1',
                'dir' => $dir,
            ]);
        }

        return $out->sortBy('name')->values();
    }

    public function find(string $slug, bool $requireEnabled = false): ?GameServer
    {
        $slug = strtolower($slug);

        foreach ($this->all() as $meta) {
            if ($meta['slug'] === $slug) {
                if ($requireEnabled && ! $meta['enabled']) {
                    return null;
                }
                $class = $meta['class'];

                if (! class_exists($class)) {
                    require_once $meta['dir'].'/Server.php';
                }

                if (! class_exists($class)) {
                    return null;
                }

                $instance = app($class);

                return $instance instanceof GameServer ? $instance : null;
            }
        }

        return null;
    }

    public static function config(string $slug, string $field, ?string $default = null): ?string
    {
        return Setting::get('server.'.strtolower($slug).'.'.$field, $default);
    }

    public static function setConfig(string $slug, string $field, ?string $value): void
    {
        Setting::set('server.'.strtolower($slug).'.'.$field, $value);
    }
}
