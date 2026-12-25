<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Models\GatewayInstance;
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

    public function find(string $slug, bool $requireEnabled = false, ?int $instanceId = null): ?PaymentGateway
    {
        $slug = strtolower($slug);

        $instanceSettings = null;

        if ($instanceId) {
            $row = GatewayInstance::query()->find($instanceId);

            if (! $row || $row->extension !== $slug) {
                return null;
            }

            if ($requireEnabled && ! $row->enabled) {
                return null;
            }

            $instanceSettings = $row->settings ?? [];
        }

        foreach ($this->all() as $meta) {
            if ($meta['slug'] === $slug) {
                if (! $instanceId && $requireEnabled && ! $meta['enabled']) {
                    return null;
                }
                $class = $meta['class'];

                if (! class_exists($class)) {
                    $defaultFile = $meta['dir'].'/Gateway.php';
                    $namedFile = $meta['dir'].'/'.class_basename($class).'.php';

                    if (is_file($defaultFile)) {
                        require_once $defaultFile;
                    } elseif (is_file($namedFile)) {
                        require_once $namedFile;
                    }
                }

                if (! class_exists($class)) {
                    return null;
                }

                $gateway = app($class);

                if (! $gateway instanceof PaymentGateway) {
                    return null;
                }

                $gateway->setInstanceConfig($instanceSettings, $instanceId);

                return $gateway;
            }
        }

        return null;
    }

    public function findByInstanceId(int $instanceId, bool $requireEnabled = false): ?PaymentGateway
    {
        $row = GatewayInstance::query()->find($instanceId);

        return $row ? $this->find($row->extension, $requireEnabled, $row->id) : null;
    }

    /**
     * Resolve a checkout selection ("slug" for the default instance
     * or "slug:{instanceId}") to a configured driver.
     */
    public function resolveSelection(string $selection, bool $requireEnabled = true): ?PaymentGateway
    {
        if (str_contains($selection, ':')) {
            [$slug, $id] = explode(':', $selection, 2);

            return ctype_digit($id) ? $this->find($slug, $requireEnabled, (int) $id) : null;
        }

        return $this->find($selection, $requireEnabled);
    }

    /** @return Collection<int, array> */
    public function enabled(): Collection
    {
        return $this->all()->where('enabled', true)->values();
    }

    /**
     * Selectable checkout entries: the default (global) instance of
     * each enabled gateway plus every enabled additional instance.
     * Each entry carries 'key' ("slug" or "slug:{id}"), 'slug',
     * 'name', 'instance_id' and, for manual, resolved 'manual' details.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function enabledEntries(): Collection
    {
        $out = collect();

        foreach ($this->enabled() as $meta) {
            $entry = $meta + ['key' => $meta['slug'], 'instance_id' => null, 'instance_name' => null];

            if ($meta['slug'] === 'manual') {
                $entry['manual'] = $this->manualDetails(null);
            }

            $out->push($entry);
        }

        foreach (GatewayInstance::query()->where('enabled', true)->orderBy('name')->get() as $row) {
            $meta = $this->all()->firstWhere('slug', $row->extension);

            if (! $meta) {
                continue;
            }

            $entry = $meta + [
                'key' => $row->extension.':'.$row->id,
                'instance_id' => $row->id,
                'instance_name' => $row->name,
            ];
            $entry['name'] = $row->name;

            if ($row->extension === 'manual') {
                $entry['manual'] = $this->manualDetails($row);
            }

            $out->push($entry);
        }

        return $out;
    }

    /** @return array{instructions: string, account: string, contact: string} */
    protected function manualDetails(?GatewayInstance $instance): array
    {
        $driver = $this->find('manual', false, $instance?->id);

        if (! $driver || ! method_exists($driver, 'instructionsText')) {
            return ['instructions' => '', 'account' => '', 'contact' => ''];
        }

        return [
            'instructions' => $driver->instructionsText(),
            'account' => $driver->accountDetailsText(),
            'contact' => $driver->contactText(),
        ];
    }

    /** @return Collection<int, GatewayInstance> */
    public function instancesFor(string $slug): Collection
    {
        return GatewayInstance::query()
            ->where('extension', strtolower($slug))
            ->orderBy('name')
            ->get();
    }

    public static function config(string $slug, string $field, ?string $default = null): ?string
    {
        return Setting::get('gateway.'.strtolower($slug).'.'.$field, $default);
    }

    public static function setConfig(string $slug, string $field, ?string $value, ?int $instanceId = null): void
    {
        if ($instanceId) {
            $row = GatewayInstance::query()->find($instanceId);

            if ($row) {
                $settings = $row->settings ?? [];
                $settings[$field] = $value;
                $row->update(['settings' => $settings]);
            }

            return;
        }

        Setting::set('gateway.'.strtolower($slug).'.'.$field, $value);
    }
}
