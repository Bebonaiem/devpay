<?php

namespace App\Services;

use App\Contracts\GameServer;
use App\Models\ServerInstance;
use App\Models\Service;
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

    public function find(string $slug, bool $requireEnabled = false, ?int $instanceId = null): ?GameServer
    {
        $slug = strtolower($slug);

        $instanceSettings = null;

        if ($instanceId) {
            $row = ServerInstance::query()->find($instanceId);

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
                    $defaultFile = $meta['dir'].'/Server.php';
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

                $driver = app($class);

                if (! $driver instanceof GameServer) {
                    return null;
                }

                $driver->setInstanceConfig($instanceSettings, $instanceId);

                return $driver;
            }
        }

        return null;
    }

    /**
     * Resolve the driver for a service, honoring the instance captured
     * at purchase time (falling back to the product's current instance,
     * then the default/global configuration).
     */
    public function findForService(Service $service, bool $requireEnabled = true): ?GameServer
    {
        $service->loadMissing('product');

        $instanceId = $service->server_instance_id ?? $service->product?->server_instance_id;

        return $this->find((string) $service->server_type, $requireEnabled, $instanceId ? (int) $instanceId : null);
    }

    /** @return Collection<int, ServerInstance> */
    public function instancesFor(string $slug): Collection
    {
        return ServerInstance::query()
            ->where('extension', strtolower($slug))
            ->orderBy('name')
            ->get();
    }

    public static function config(string $slug, string $field, ?string $default = null): ?string
    {
        return Setting::get('server.'.strtolower($slug).'.'.$field, $default);
    }

    public static function setConfig(string $slug, string $field, ?string $value, ?int $instanceId = null): void
    {
        if ($instanceId) {
            $row = ServerInstance::query()->find($instanceId);

            if ($row) {
                $settings = $row->settings ?? [];
                $settings[$field] = $value;
                $row->update(['settings' => $settings]);
            }

            return;
        }

        Setting::set('server.'.strtolower($slug).'.'.$field, $value);
    }
}
