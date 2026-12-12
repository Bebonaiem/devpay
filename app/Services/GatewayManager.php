<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Discovers payment gateways from the gateways/ folder.
 *
 * To add a gateway, drop a folder like gateways/PayPal/ containing:
 *   - config.json  (slug, name, version, author, class, fields[])
 *   - Gateway.php  (implements App\Contracts\PaymentGateway)
 * It appears in Admin → Gateways automatically.
 */
class GatewayManager
{
    /**
     * @return Collection<int, array{slug: string, name: string, version: string, author: string, class: string, fields: array, enabled: bool, dir: string}>
     */
    public function all(): Collection
    {
        $out = collect();
        $base = base_path('gateways');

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

    /**
     * @return array{slug: string, name: string, version: string, author: string, class: string, fields: array, enabled: bool, dir: string}|null
     */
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

        return [
            'slug' => $slug,
            'name' => (string) ($json['name'] ?? $slug),
            'version' => (string) ($json['version'] ?? '1.0.0'),
            'author' => (string) ($json['author'] ?? ''),
            'class' => (string) $json['class'],
            'fields' => $json['fields'] ?? [],
            'enabled' => Setting::get("gateway.{$slug}.enabled", '0') === '1',
            'dir' => $dir,
        ];
    }

    public function find(string $slug, bool $requireEnabled = false): ?PaymentGateway
    {
        $slug = strtolower($slug);

        foreach ($this->all() as $meta) {
            if ($meta['slug'] === $slug) {
                if ($requireEnabled && ! $meta['enabled']) {
                    return null;
                }
                $class = $meta['class'];

                if (! class_exists($class)) {
                    require_once $meta['dir'].'/Gateway.php';
                }

                if (! class_exists($class)) {
                    return null;
                }

                $instance = app($class);

                return $instance instanceof PaymentGateway ? $instance : null;
            }
        }

        return null;
    }

    /** @return Collection<int, array> */
    public function enabled(): Collection
    {
        return $this->all()->where('enabled', true)->values();
    }

    public static function config(string $slug, string $field, ?string $default = null): ?string
    {
        return Setting::get('gateway.'.strtolower($slug).'.'.$field, $default);
    }

    public static function setConfig(string $slug, string $field, ?string $value): void
    {
        Setting::set('gateway.'.strtolower($slug).'.'.$field, $value);
    }
}
