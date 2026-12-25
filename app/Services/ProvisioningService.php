<?php

namespace App\Services;

use App\Contracts\GameServer;
use App\Events\ServiceCreated;
use App\Events\ServiceSuspended;
use App\Events\ServiceTerminated;
use App\Events\ServiceTransferred;
use App\Events\ServiceUnsuspended;
use App\Jobs\Server\CreateJob;
use App\Jobs\Server\SuspendJob;
use App\Jobs\Server\TerminateJob;
use App\Jobs\Server\UnsuspendJob;
use App\Jobs\Server\UpgradeJob;
use App\Models\Product;
use App\Models\ServerInstance;
use App\Models\Service;
use App\Models\User;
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
        protected NotificationService $notifications,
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

    protected function needsDriver(Service $service): bool
    {
        return ! in_array($service->server_type, ['none', '', null], true);
    }

    protected function driver(Service $service): ?GameServer
    {
        if (! $this->needsDriver($service)) {
            return null;
        }

        return $this->servers->findForService($service);
    }

    protected function missingDriver(Service $service): bool
    {
        return $this->needsDriver($service) && $this->driver($service) === null;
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

    /**
     * Queue the provisioning job (Paymenter-style). With the sync
     * queue driver this executes inline; the *Now methods below hold
     * the synchronous implementation used by jobs and cron commands.
     */
    public function createServer(Service $service): bool
    {
        if (! $this->needsDriver($service)) {
            return $this->createServerNow($service);
        }

        if ($this->missingDriver($service)) {
            Log::error('Provisioning failed: server driver missing or disabled', ['service' => $service->id, 'server_type' => $service->server_type]);

            return false;
        }

        return $this->dispatchJob(new CreateJob($service), 'Create provisioning');
    }

    public function createServerNow(Service $service): bool
    {
        if (! $this->needsDriver($service)) {
            $service->update(['status' => Service::STATUS_ACTIVE]);
            $this->webhooks->dispatch('service.created', $this->eventPayload($service->fresh()), $service->user_id);
            event(new ServiceCreated($service->fresh()));

            return true;
        }

        $driver = $this->driver($service);

        if (! $driver) {
            Log::error('Provisioning failed: server driver missing or disabled', ['service' => $service->id, 'server_type' => $service->server_type]);

            return false;
        }

        try {
            ['settings' => $settings, 'properties' => $properties] = $this->context($service);
            $driver->createServer($service->fresh(), $settings, $properties);
            $service->update(['status' => Service::STATUS_ACTIVE]);
            $this->webhooks->dispatch('service.created', $this->eventPayload($service->fresh()), $service->user_id);
            event(new ServiceCreated($service->fresh()));

            return true;
        } catch (\Throwable $e) {
            Log::error('Provisioning failed', ['service' => $service->id, 'error' => $e->getMessage()]);

            // Keep status pending so admin / billing:retry-provisioning can retry.
            return false;
        }
    }

    public function suspendServer(Service $service): bool
    {
        if ($this->missingDriver($service)) {
            Log::error('Suspend failed: server driver missing or disabled', ['service' => $service->id, 'server_type' => $service->server_type]);

            return false;
        }

        return $this->driver($service)
            ? $this->dispatchJob(new SuspendJob($service), 'Suspend')
            : $this->suspendServerNow($service);
    }

    public function suspendServerNow(Service $service): bool
    {
        if ($this->missingDriver($service)) {
            Log::error('Suspend failed: server driver missing or disabled', ['service' => $service->id, 'server_type' => $service->server_type]);

            return false;
        }

        $driver = $this->driver($service);

        if ($driver) {
            try {
                ['settings' => $settings, 'properties' => $properties] = $this->context($service);
                $driver->suspendServer($service, $settings, $properties);
            } catch (\Throwable $e) {
                Log::error('Suspend failed', ['service' => $service->id, 'error' => $e->getMessage()]);

                return false;
            }
        }

        $service->update(['status' => Service::STATUS_SUSPENDED, 'suspended_at' => now()]);
        $this->webhooks->dispatch('service.suspended', $this->eventPayload($service->fresh()), $service->user_id);
        event(new ServiceSuspended($service->fresh()));

        return true;
    }

    public function unsuspendServer(Service $service): bool
    {
        if ($this->missingDriver($service)) {
            Log::error('Unsuspend failed: server driver missing or disabled', ['service' => $service->id, 'server_type' => $service->server_type]);

            return false;
        }

        return $this->driver($service)
            ? $this->dispatchJob(new UnsuspendJob($service), 'Unsuspend')
            : $this->unsuspendServerNow($service);
    }

    public function unsuspendServerNow(Service $service): bool
    {
        if ($this->missingDriver($service)) {
            Log::error('Unsuspend failed: server driver missing or disabled', ['service' => $service->id, 'server_type' => $service->server_type]);

            return false;
        }

        $driver = $this->driver($service);

        if ($driver) {
            try {
                ['settings' => $settings, 'properties' => $properties] = $this->context($service);
                $driver->unsuspendServer($service, $settings, $properties);
            } catch (\Throwable $e) {
                Log::error('Unsuspend failed', ['service' => $service->id, 'error' => $e->getMessage()]);

                return false;
            }
        }

        $service->update(['status' => Service::STATUS_ACTIVE, 'suspended_at' => null]);
        $this->webhooks->dispatch('service.unsuspended', $this->eventPayload($service->fresh()), $service->user_id);
        event(new ServiceUnsuspended($service->fresh()));

        return true;
    }

    public function terminateServer(Service $service): bool
    {
        if ($this->missingDriver($service)) {
            Log::error('Terminate failed: server driver missing or disabled', ['service' => $service->id, 'server_type' => $service->server_type]);

            return false;
        }

        return $this->driver($service)
            ? $this->dispatchJob(new TerminateJob($service), 'Terminate')
            : $this->terminateServerNow($service);
    }

    public function terminateServerNow(Service $service): bool
    {
        $wasTerminated = $service->status === Service::STATUS_TERMINATED;

        if ($this->missingDriver($service)) {
            Log::error('Terminate failed: server driver missing or disabled', ['service' => $service->id, 'server_type' => $service->server_type]);

            return false;
        }

        $driver = $this->driver($service);

        if ($driver) {
            try {
                ['settings' => $settings, 'properties' => $properties] = $this->context($service);
                $driver->terminateServer($service, $settings, $properties);
            } catch (\Throwable $e) {
                Log::error('Terminate failed', ['service' => $service->id, 'error' => $e->getMessage()]);

                return false;
            }
        }

        $service->update(['status' => Service::STATUS_TERMINATED, 'terminated_at' => now()]);

        if (! $wasTerminated) {
            $service->loadMissing('product');

            if ($service->product && $service->product->stock !== null) {
                $service->product->increment('stock');
            }
        }

        $this->webhooks->dispatch('service.terminated', $this->eventPayload($service->fresh()), $service->user_id);
        event(new ServiceTerminated($service->fresh()));

        return true;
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
            if ($service->server_instance_id) {
                $instance = ServerInstance::query()->find($service->server_instance_id);

                if (! $instance || $instance->extension !== 'pterodactyl') {
                    return false;
                }

                $settings = $instance->settings ?? [];
                $client = new PterodactylClient($settings['url'] ?? null, $settings['key'] ?? null, $settings['client_key'] ?? null);
            } else {
                $client = new PterodactylClient;
            }

            $attrs = $client->server((int) $service->ptero_server_id, ['allocations']);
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

    public function upgradeServer(Service $service, Product $newProduct): bool
    {
        if (! $this->needsDriver($service)) {
            return $this->upgradeServerNow($service, $newProduct);
        }

        if ($this->missingDriver($service)) {
            Log::error('Upgrade failed: server driver missing or disabled', ['service' => $service->id, 'server_type' => $service->server_type]);

            return false;
        }

        return $this->dispatchJob(new UpgradeJob($service, $newProduct->id), 'Upgrade');
    }

    /**
     * Move service ownership to another site user. The panel owner is
     * updated first (when the service has a panel server); if that
     * fails the database ownership is left untouched.
     */
    public function transferOwnership(Service $service, User $newOwner): bool
    {
        if ($this->missingDriver($service)) {
            Log::error('Transfer failed: server driver missing or disabled', ['service' => $service->id, 'server_type' => $service->server_type]);

            return false;
        }

        $fromUserId = (int) $service->user_id;
        $driver = $this->driver($service);

        if ($driver) {
            try {
                ['settings' => $settings, 'properties' => $properties] = $this->context($service);
                $driver->transferServer($service, $newOwner, $settings, $properties);
            } catch (\Throwable $e) {
                Log::error('Panel ownership transfer failed', ['service' => $service->id, 'new_owner_id' => $newOwner->id, 'error' => $e->getMessage()]);

                return false;
            }
        }

        $service->update(['user_id' => $newOwner->id]);

        $this->webhooks->dispatch('service.transferred', array_merge($this->eventPayload($service->fresh()), [
            'from_user_id' => $fromUserId,
            'to_user_id' => $newOwner->id,
        ]), $newOwner->id);

        event(new ServiceTransferred($service->fresh()));

        return true;
    }

    /** Rename the service (panel first when provisioned, then local properties). */
    public function renameServer(Service $service, string $name): bool
    {
        $name = trim($name);

        if ($name === ($service->properties['server_name'] ?? null)) {
            return true;
        }

        if ($this->missingDriver($service)) {
            Log::error('Rename failed: server driver missing or disabled', ['service' => $service->id, 'server_type' => $service->server_type]);

            return false;
        }

        $driver = $this->driver($service);

        if ($driver) {
            try {
                ['settings' => $settings, 'properties' => $properties] = $this->context($service);
                $driver->renameServer($service, $name, $settings, $properties);
            } catch (\Throwable $e) {
                Log::error('Panel server rename failed', ['service' => $service->id, 'error' => $e->getMessage()]);

                return false;
            }
        }

        $service->update(['properties' => array_merge($service->properties ?? [], ['server_name' => $name])]);

        return true;
    }

    public function upgradeServerNow(Service $service, Product $newProduct): bool
    {
        if ((int) $service->product_id === $newProduct->id) {
            return true;
        }

        $service->loadMissing('product');
        $oldProduct = $service->product;

        if (! $this->needsDriver($service)) {
            $service->update([
                'product_id' => $newProduct->id,
                'properties' => array_merge($service->properties ?? [], $newProduct->settings ?? []),
            ]);

            $this->moveStock($oldProduct, $newProduct);

            return true;
        }

        $driver = $this->driver($service);

        if (! $driver) {
            Log::error('Upgrade failed: server driver missing or disabled', ['service' => $service->id, 'server_type' => $service->server_type]);

            return false;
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

            return false;
        }

        // The driver may have resolved and persisted the primary
        // allocation during the upgrade; the new product's settings
        // (allocation_id null = auto) must not clobber it.
        $service->refresh();

        if (empty($pendingProperties['allocation_id']) && ! empty($service->properties['allocation_id'] ?? null)) {
            $pendingProperties['allocation_id'] = $service->properties['allocation_id'];
        }

        $service->update([
            'product_id' => $newProduct->id,
            'properties' => $pendingProperties,
        ]);

        $this->moveStock($oldProduct, $newProduct);

        return true;
    }

    protected function moveStock(?Product $old, ?Product $new): void
    {
        if ($old && $old->stock !== null) {
            $old->increment('stock');
        }

        if ($new && $new->stock !== null) {
            $new->newQuery()->whereKey($new->id)->whereNotNull('stock')->decrement('stock');
            $new->refresh();

            if ((int) $new->stock <= 0) {
                $this->notifications->sendToAdmins('product.out_of_stock', ['product' => $new]);

                $this->webhooks->dispatch('product.out_of_stock', [
                    'product_id' => $new->id,
                    'product_slug' => $new->slug,
                    'product_name' => $new->name(),
                ]);
            }
        }
    }

    /**
     * Dispatch a lifecycle job. Returns false when dispatch itself or
     * (on the sync driver) the inline execution fails, preserving the
     * boolean contract callers already rely on.
     */
    protected function dispatchJob(object $job, string $context): bool
    {
        try {
            dispatch($job);

            return true;
        } catch (\Throwable $e) {
            Log::error($context.' dispatch failed', ['error' => $e->getMessage()]);

            return false;
        }
    }
}
