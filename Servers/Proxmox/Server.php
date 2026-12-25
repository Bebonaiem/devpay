<?php

namespace Servers\Proxmox;

use App\Contracts\GameServer;
use App\Models\Service;
use App\Models\User;
use App\Traits\InstanceConfigurable;
use Illuminate\Support\Facades\Http;

/**
 * Proxmox VE driver using API tokens (PVEAPIToken=id=secret).
 * Supports LXC/QEMU lifecycle: test, status, power, suspend/unsuspend, terminate.
 */
class Server implements GameServer
{
    use InstanceConfigurable;

    protected string $cfgKind = 'server';

    protected string $cfgSlug = 'proxmox';

    public function slug(): string
    {
        return 'proxmox';
    }

    protected function client()
    {
        $url = rtrim((string) $this->cfg('url'), '/');
        $tokenId = (string) $this->cfg('token_id');
        $secret = (string) $this->cfg('token_secret');

        if ($url === '' || $tokenId === '' || $secret === '') {
            throw new \RuntimeException('Proxmox VE is not configured.');
        }

        return Http::baseUrl($url.'/api2/json')
            ->withHeaders(['Authorization' => "PVEAPIToken={$tokenId}={$secret}"])
            ->acceptJson()
            ->timeout(15);
    }

    public function fetchOptions(): array
    {
        $nodes = $this->client()->get('/nodes')->throw()->json('data', []);

        return [
            'nodes' => array_map(fn ($n) => ['id' => $n['node'], 'name' => $n['node']], (array) $nodes),
        ];
    }

    public function createServer(Service $service, array $settings, array $properties): void
    {
        $node = (string) ($settings['node'] ?? $this->cfg('node') ?? '');
        if ($node === '') {
            throw new \RuntimeException('Proxmox node is required.');
        }

        $vmid = (int) ($properties['vmid'] ?? $this->client()->get('/cluster/nextid')->throw()->json('data'));
        $payload = [
            'vmid' => $vmid,
            'hostname' => (string) ($properties['server_name'] ?? 'srv-'.$service->id),
            'memory' => (int) ($settings['memory'] ?? 1024),
            'cores' => (int) ($settings['cores'] ?? 1),
            'ostemplate' => (string) ($settings['ostemplate'] ?? ''),
            'storage' => (string) ($settings['storage'] ?? 'local-lvm'),
            'rootfs' => ($settings['storage'] ?? 'local-lvm').':'.max(1, (int) ($settings['disk'] ?? 10)),
            'start' => 1,
        ];

        $this->client()->asForm()->post("/nodes/{$node}/lxc", $payload)->throw();

        $service->update([
            'ptero_server_id' => $vmid,
            'properties' => array_merge($service->properties ?? [], [
                'vmid' => $vmid,
                'node' => $node,
            ]),
        ]);
    }

    public function suspendServer(Service $service, array $settings, array $properties): void
    {
        $node = (string) ($properties['node'] ?? $this->cfg('node') ?? '');
        $vmid = (int) ($properties['vmid'] ?? $service->ptero_server_id ?? 0);

        if ($node !== '' && $vmid > 0) {
            $this->client()->post("/nodes/{$node}/lxc/{$vmid}/status/stop")->throw();
        }
    }

    public function unsuspendServer(Service $service, array $settings, array $properties): void
    {
        $node = (string) ($properties['node'] ?? $this->cfg('node') ?? '');
        $vmid = (int) ($properties['vmid'] ?? $service->ptero_server_id ?? 0);

        if ($node !== '' && $vmid > 0) {
            $this->client()->post("/nodes/{$node}/lxc/{$vmid}/status/start")->throw();
        }
    }

    public function terminateServer(Service $service, array $settings, array $properties): void
    {
        $node = (string) ($properties['node'] ?? $this->cfg('node') ?? '');
        $vmid = (int) ($properties['vmid'] ?? $service->ptero_server_id ?? 0);

        if ($node !== '' && $vmid > 0) {
            $this->client()->delete("/nodes/{$node}/lxc/{$vmid}", ['purge' => 1])->throw();
        }
    }

    public function upgradeServer(Service $service, array $settings, array $properties): void
    {
        $node = (string) ($properties['node'] ?? $this->cfg('node') ?? '');
        $vmid = (int) ($properties['vmid'] ?? $service->ptero_server_id ?? 0);

        if ($node !== '' && $vmid > 0) {
            $this->client()->asForm()->put("/nodes/{$node}/lxc/{$vmid}/config", [
                'memory' => (int) ($settings['memory'] ?? 1024),
                'cores' => (int) ($settings['cores'] ?? 1),
            ])->throw();
        }
    }

    public function transferServer(Service $service, User $newOwner, array $settings, array $properties): void
    {
        // Ownership lives inside Devliopay; Proxmox tokens remain scoped to admin.
    }

    public function renameServer(Service $service, string $name, array $settings, array $properties): void
    {
        $node = (string) ($properties['node'] ?? $this->cfg('node') ?? '');
        $vmid = (int) ($properties['vmid'] ?? $service->ptero_server_id ?? 0);

        if ($node !== '' && $vmid > 0) {
            $this->client()->asForm()->put("/nodes/{$node}/lxc/{$vmid}/config", [
                'hostname' => substr($name, 0, 64),
            ])->throw();
        }
    }

    public function loginUrl(Service $service, array $settings, array $properties): ?string
    {
        $url = rtrim((string) $this->cfg('url'), '/');

        return $url !== '' ? $url : null;
    }

    public function nodeStatus(): array
    {
        $nodes = $this->client()->get('/nodes')->throw()->json('data', []);

        return array_map(fn ($n) => [
            'name' => (string) ($n['node'] ?? 'node'),
            'online' => ($n['status'] ?? '') === 'online',
        ], (array) $nodes);
    }

    public function testConnection(): array
    {
        try {
            $nodes = $this->fetchOptions()['nodes'];

            return ['ok' => true, 'message' => 'Connected — '.count($nodes).' node(s) found.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function powerAction(Service $service, string $signal): bool
    {
        $map = ['start' => 'start', 'stop' => 'stop', 'restart' => 'reboot', 'kill' => 'stop'];
        $action = $map[strtolower($signal)] ?? null;
        $node = (string) ($service->properties['node'] ?? $this->cfg('node') ?? '');
        $vmid = (int) ($service->properties['vmid'] ?? $service->ptero_server_id ?? 0);

        if (! $action || $node === '' || $vmid <= 0) {
            return false;
        }

        return $this->client()->post("/nodes/{$node}/lxc/{$vmid}/status/{$action}")->successful();
    }

    public function eggsForNest(int $nestId): array
    {
        return [];
    }

    public function allocationsForNode(int $nodeId): array
    {
        return [];
    }

    public function getProductConfig(array $values = []): array
    {
        return [
            ['name' => 'node', 'label' => 'Proxmox Node', 'type' => 'text', 'required' => true],
            ['name' => 'ostemplate', 'label' => 'LXC Template', 'type' => 'text', 'required' => true],
            ['name' => 'storage', 'label' => 'Storage Pool', 'type' => 'text', 'default' => 'local-lvm'],
            ['name' => 'memory', 'label' => 'Memory', 'type' => 'number', 'suffix' => 'MB', 'default' => 1024, 'min_value' => 128],
            ['name' => 'cores', 'label' => 'CPU Cores', 'type' => 'number', 'default' => 1, 'min_value' => 1],
            ['name' => 'disk', 'label' => 'Disk', 'type' => 'number', 'suffix' => 'GB', 'default' => 10, 'min_value' => 1],
        ];
    }

    public function getServiceActions(Service $service): array
    {
        return ['start', 'restart', 'stop'];
    }
}
