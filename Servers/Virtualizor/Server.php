<?php

namespace Servers\Virtualizor;

use App\Contracts\GameServer;
use App\Models\Service;
use App\Models\User;
use App\Traits\InstanceConfigurable;
use Illuminate\Support\Facades\Http;

/**
 * Virtualizor VPS driver using admin API key + pass.
 */
class Server implements GameServer
{
    use InstanceConfigurable;

    protected string $cfgKind = 'server';

    protected string $cfgSlug = 'virtualizor';

    public function slug(): string
    {
        return 'virtualizor';
    }

    /** @param array<string, mixed> $params */
    protected function call(string $act, array $params = [], string $method = 'GET'): array
    {
        $url = rtrim((string) $this->cfg('url'), '/');
        $key = (string) $this->cfg('api_key');
        $pass = (string) $this->cfg('api_pass');

        if ($url === '' || $key === '' || $pass === '') {
            throw new \RuntimeException('Virtualizor is not configured.');
        }

        $query = array_merge([
            'act' => $act,
            'api' => 'json',
            'apikey' => $key,
            'apipass' => $pass,
        ], $params);

        $request = Http::timeout(15)->acceptJson();
        $response = $method === 'POST'
            ? $request->asForm()->post($url.'/index.php?'.http_build_query(['act' => $act, 'api' => 'json', 'apikey' => $key, 'apipass' => $pass]), $params)
            : $request->get($url.'/index.php', $query);

        $response->throw();

        return (array) $response->json();
    }

    public function fetchOptions(): array
    {
        $plans = $this->call('plans')['plans'] ?? [];

        return [
            'plans' => array_map(fn ($p) => ['id' => $p['plid'] ?? '', 'name' => $p['plan_name'] ?? 'Plan'], (array) $plans),
        ];
    }

    public function createServer(Service $service, array $settings, array $properties): void
    {
        $res = $this->call('addvs_v2', [
            'hostname' => (string) ($properties['server_name'] ?? 'vps-'.$service->id),
            'user_email' => (string) $service->user->email,
            'plid' => (int) ($settings['plan_id'] ?? 0),
            'osid' => (int) ($settings['os_id'] ?? 0),
            'virt' => (string) ($settings['virt'] ?? 'kvm'),
            'addvps' => 1,
        ], 'POST');

        $vpsId = (int) ($res['vs_info']['vpsid'] ?? 0);
        if ($vpsId <= 0) {
            throw new \RuntimeException('Virtualizor did not return a VPS ID.');
        }

        $service->update([
            'ptero_server_id' => $vpsId,
            'properties' => array_merge($service->properties ?? [], [
                'vpsid' => $vpsId,
            ]),
        ]);
    }

    public function suspendServer(Service $service, array $settings, array $properties): void
    {
        $vpsId = (int) ($properties['vpsid'] ?? $service->ptero_server_id ?? 0);
        if ($vpsId > 0) {
            $this->call('vs', ['suspend' => $vpsId]);
        }
    }

    public function unsuspendServer(Service $service, array $settings, array $properties): void
    {
        $vpsId = (int) ($properties['vpsid'] ?? $service->ptero_server_id ?? 0);
        if ($vpsId > 0) {
            $this->call('vs', ['unsuspend' => $vpsId]);
        }
    }

    public function terminateServer(Service $service, array $settings, array $properties): void
    {
        $vpsId = (int) ($properties['vpsid'] ?? $service->ptero_server_id ?? 0);
        if ($vpsId > 0) {
            $this->call('vs', ['delete' => $vpsId]);
        }
    }

    public function upgradeServer(Service $service, array $settings, array $properties): void
    {
        $vpsId = (int) ($properties['vpsid'] ?? $service->ptero_server_id ?? 0);
        if ($vpsId > 0 && ! empty($settings['plan_id'])) {
            $this->call('managevps', ['vpsid' => $vpsId, 'plid' => (int) $settings['plan_id'], 'editvps' => 1], 'POST');
        }
    }

    public function transferServer(Service $service, User $newOwner, array $settings, array $properties): void {}

    public function renameServer(Service $service, string $name, array $settings, array $properties): void
    {
        $vpsId = (int) ($properties['vpsid'] ?? $service->ptero_server_id ?? 0);
        if ($vpsId > 0) {
            $this->call('managevps', ['vpsid' => $vpsId, 'hostname' => substr($name, 0, 64), 'editvps' => 1], 'POST');
        }
    }

    public function loginUrl(Service $service, array $settings, array $properties): ?string
    {
        $url = rtrim((string) $this->cfg('url'), '/');

        return $url !== '' ? preg_replace('/:4085$/', ':4083', $url) : null;
    }

    public function nodeStatus(): array
    {
        $res = $this->call('listservers');
        $servers = $res['servs'] ?? [];

        return array_map(fn ($s) => [
            'name' => (string) ($s['server_name'] ?? 'Virtualizor'),
            'online' => true,
        ], (array) $servers);
    }

    public function testConnection(): array
    {
        try {
            $res = $this->call('plans');

            return ['ok' => true, 'message' => 'Connected — '.count((array) ($res['plans'] ?? [])).' plan(s) found.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function powerAction(Service $service, string $signal): bool
    {
        $map = ['start' => 'start', 'stop' => 'stop', 'restart' => 'restart', 'kill' => 'poweroff'];
        $action = $map[strtolower($signal)] ?? null;
        $vpsId = (int) ($service->properties['vpsid'] ?? $service->ptero_server_id ?? 0);

        if (! $action || $vpsId <= 0) {
            return false;
        }

        $this->call('vs', ['action' => $action, 'serid' => 0, 'vpsid' => $vpsId]);

        return true;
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
            ['name' => 'plan_id', 'label' => 'Virtualizor Plan ID', 'type' => 'number', 'required' => true],
            ['name' => 'os_id', 'label' => 'OS Template ID', 'type' => 'number', 'required' => true],
            ['name' => 'virt', 'label' => 'Virtualization (kvm/lxc/openvz)', 'type' => 'text', 'default' => 'kvm'],
        ];
    }

    public function getServiceActions(Service $service): array
    {
        return ['start', 'restart', 'stop'];
    }
}
