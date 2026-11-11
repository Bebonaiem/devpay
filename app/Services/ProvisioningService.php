<?php

namespace App\Services;

use App\Contracts\GameServer;
use App\Models\Product;
use App\Models\Service;
use App\Services\Pterodactyl\PterodactylClient;
use Illuminate\Support\Facades\Log;

/**
 * Dispatches lifecycle actions to the right server driver
 * (Servers/{Slug}/Server.php) based on the product's server_type.
 */
class ProvisioningService
{
    public function __construct(
        protected ServerManager $servers,
        protected OutgoingWebhookService $webhooks,
    ) {}

    /** @return array{settings: array, properties: array} */
    protected function context(Service $service): array
    {
        $service->loadMissing('product');

        return [
            'settings' => $service->product->settings ?? [],
            'properties' => $service->properties ?? [],
        ];
    }

    protected function driver(Service $service): ?GameServer
    {
        if ($service->server_type === 'none' || $service->server_type === '') {
            return null;
        }

        return $this->servers->find($service->server_type);
    }

    /** @return array<string, mixed> */
    protected function eventPayload(Service $service): array
    {
        return [
            'service_id' => $service->id,
            'user_id' => $service->user_id,
            'status' => $service->status,
        ];
    }

    public function createServer(Service $service): void
    {
        $driver = $this->driver($service);

        if (! $driver) {
            $service->update(['status' => Service::STATUS_ACTIVE]);
            $this->webhooks->dispatch('service.created', $this->eventPayload($service->fresh()));

            return;
        }

        try {
            ['settings' => $settings, 'properties' => $properties] = $this->context($service);
            $driver->createServer($service->fresh(), $settings, $properties);
            $service->update(['status' => Service::STATUS_ACTIVE]);
            $this->webhooks->dispatch('service.created', $this->eventPayload($service->fresh()));
        } catch (\Throwable $e) {
            Log::error('Provisioning failed', ['service' => $service->id, 'error' => $e->getMessage()]);
            // Keep status pending so admin can retry from the panel.
        }
    }

    public function suspendServer(Service $service): void
    {
        $driver = $this->driver($service);

        if ($driver) {
            try {
                ['settings' => $settings, 'properties' => $properties] = $this->context($service);
                $driver->suspendServer($service, $settings, $properties);
            } catch (\Throwable $e) {
                Log::error('Suspend failed', ['service' => $service->id, 'error' => $e->getMessage()]);

                return;
            }
        }

        $service->update(['status' => Service::STATUS_SUSPENDED, 'suspended_at' => now()]);
        $this->webhooks->dispatch('service.suspended', $this->eventPayload($service->fresh()));
    }

    public function unsuspendServer(Service $service): void
    {
        $driver = $this->driver($service);

        if ($driver) {
            try {
                ['settings' => $settings, 'properties' => $properties] = $this->context($service);
                $driver->unsuspendServer($service, $settings, $properties);
            } catch (\Throwable $e) {
                Log::error('Unsuspend failed', ['service' => $service->id, 'error' => $e->getMessage()]);

                return;
            }
        }

        $service->update(['status' => Service::STATUS_ACTIVE, 'suspended_at' => null]);
        $this->webhooks->dispatch('service.unsuspended', $this->eventPayload($service->fresh()));
    }

    public function terminateServer(Service $service): void
    {
        $driver = $this->driver($service);

        if ($driver) {
            try {
                ['settings' => $settings, 'properties' => $properties] = $this->context($service);
                $driver->terminateServer($service, $settings, $properties);
            } catch (\Throwable $e) {
                Log::error('Terminate failed', ['service' => $service->id, 'error' => $e->getMessage()]);

                return;
            }
        }

        $service->update(['status' => Service::STATUS_TERMINATED, 'terminated_at' => now()]);
        $this->webhooks->dispatch('service.terminated', $this->eventPayload($service->fresh()));
    }

    /**
     * Pull live state from the panel into properties.panel.
     * Returns false when there is nothing to sync (no driver/link).
     */
    public function syncFromPanel(Service $service): bool
    {
        if ($service->server_type !== 'pterodactyl' || ! $service->ptero_server_id) {
            return false;
        }

        try {
            $attrs = (new PterodactylClient)->server((int) $service->ptero_server_id, ['allocations']);
        } catch (\Throwable $e) {
            Log::warning('Panel sync failed', ['service' => $service->id, 'error' => $e->getMessage()]);

            return false;
        }

        $connection = null;
        $ip = null;
        $port = null;
        $allocs = $attrs['relationships']['allocations']['data'] ?? $attrs['allocations'] ?? [];
        $primary = null;
        foreach ($allocs as $item) {
            $a = $item['attributes'] ?? $item;
            if (! empty($a['is_default'])) {
                $primary = $a;
                break;
            }
        }
        if (! $primary && ! empty($allocs[0])) {
            $primary = $allocs[0]['attributes'] ?? $allocs[0];
        }
        if ($primary) {
            $ip = ! empty($primary['ip_alias']) ? $primary['ip_alias'] : ($primary['ip'] ?? null);
            $port = $primary['port'] ?? null;
            if ($ip && $port) {
                $connection = $ip.':'.$port;
            }
        }

        $panelData = [
            'suspended' => (bool) ($attrs['suspended'] ?? false),
            'identifier' => $attrs['identifier'] ?? null,
            'uuid' => $attrs['uuid'] ?? null,
            'name' => $attrs['name'] ?? null,
            'synced_at' => now()->toIso8601String(),
        ];
        if ($connection) {
            $panelData['connection'] = $connection;
            $panelData['ip'] = $ip;
            $panelData['port'] = $port;
        }

        $props = $service->properties ?? [];
        if ($connection) {
            $props['connection'] = $connection;
            $props['ip'] = $ip;
            $props['port'] = $port;
        }
        $props['panel'] = array_merge($props['panel'] ?? [], $panelData);

        $service->update(['properties' => $props]);

        return true;
    }

    public function upgradeServer(Service $service, Product $newProduct): void
    {
        $driver = $this->driver($service);

        if (! $driver) {
            $service->update([
                'product_id' => $newProduct->id,
                'properties' => array_merge($service->properties ?? [], $newProduct->settings ?? []),
            ]);

            return;
        }

        $pendingProperties = array_merge($service->properties ?? [], $newProduct->settings ?? []);

        try {
            $service->loadMissing('product');
            $driver->upgradeServer(
                $service,
                $service->product->settings ?? [],
                $pendingProperties
            );
        } catch (\Throwable $e) {
            Log::error('Upgrade failed', ['service' => $service->id, 'error' => $e->getMessage()]);

            return;
        }

        $service->update([
            'product_id' => $newProduct->id,
            'properties' => $pendingProperties,
        ]);
    }
}
