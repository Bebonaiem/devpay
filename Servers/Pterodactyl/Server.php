<?php

namespace Servers\Pterodactyl;

use App\Contracts\GameServer;
use App\Models\Service;
use App\Services\Pterodactyl\PterodactylClient;
use App\Services\Pterodactyl\ServerManagerConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pterodactyl panel driver: provisioning + lifecycle + discovery.
 * Product settings keys used:
 *   nest_id, egg_id, docker_image, startup, environment(json),
 *   memory, swap, disk, io, cpu, databases, backups, allocations,
 *   node_id (auto-picks a free allocation), allocation_id (explicit),
 *   location_ids (array, used with node-less deploy)
 */
class Server implements GameServer
{
    protected function client(): PterodactylClient
    {
        return new PterodactylClient;
    }

    public function slug(): string
    {
        return 'pterodactyl';
    }

    public function fetchOptions(): array
    {
        $client = $this->client();

        $map = fn (array $items) => collect($items)
            ->map(fn ($i) => $i['attributes'] ?? $i)
            ->map(fn ($a) => ['id' => $a['id'] ?? null, 'name' => $a['name'] ?? ('#'.($a['id'] ?? '?'))])
            ->filter(fn ($a) => $a['id'] !== null)
            ->values()
            ->all();

        $nests = $map($client->nests());
        $firstNest = $nests[0]['id'] ?? null;

        return [
            'nests' => $nests,
            'eggs' => $firstNest ? $map($client->eggs((int) $firstNest)) : [],
            'nodes' => $map($client->nodes()),
            'locations' => $map($client->locations()),
        ];
    }

    public function eggsForNest(int $nestId): array
    {
        return collect($this->client()->eggs($nestId))
            ->map(fn ($i) => $i['attributes'] ?? $i)
            ->map(fn ($a) => [
                'id' => $a['id'] ?? null,
                'name' => $a['name'] ?? ('#'.($a['id'] ?? '?')),
                'docker_image' => $a['docker_image'] ?? null,
                'startup' => $a['startup'] ?? null,
            ])
            ->filter(fn ($a) => $a['id'] !== null)
            ->values()
            ->all();
    }

    /**
     * Allocations of a node for the admin dropdown.
     * Free ones first; assigned ones marked so admin avoids them.
     *
     * @return array<int, array{id: int, label: string, free: bool}>
     */
    public function allocationsForNode(int $nodeId): array
    {
        $list = collect($this->client()->nodeAllocations($nodeId))
            ->map(fn ($i) => $i['attributes'] ?? $i)
            ->map(fn ($a) => [
                'id' => (int) $a['id'],
                'label' => ($a['ip'] ?? '?').':'.($a['port'] ?? '?').(empty($a['assigned']) ? '' : ' — used'),
                'free' => empty($a['assigned']),
            ])
            ->sortByDesc('free')
            ->values()
            ->all();

        return $list;
    }

    public function createServer(Service $service, array $settings, array $properties): void
    {
        $merged = array_merge($settings, $properties);
        $service->loadMissing('user');

        if (empty($merged['egg_id'])) {
            throw new \RuntimeException('Missing egg_id in product settings. Edit the product and pick a nest/egg.');
        }

        $client = $this->client();
        $email = $service->user->email;

        // Reuse the linked panel account by ID first — the client may have
        // changed their email in the panel, so email lookup alone would
        // create a duplicate account.
        $pteroUser = $this->resolvePanelUser($client, $service);

        if (! $pteroUser) {
            // Keep the unique user-id suffix inside the 32-char limit so
            // long email local-parts cannot collide after truncation.
            $suffix = (string) $service->user_id;
            $base = Str::slug(strtok($email, '@') ?: 'user') ?: 'user';
            $username = substr($base, 0, max(1, 32 - strlen($suffix))).$suffix;
            $pteroUser = $client->createUser([
                'email' => $email,
                'username' => $username,
                'first_name' => substr($service->user->first_name ?: $service->user->name, 0, 32),
                'last_name' => substr($service->user->last_name ?: 'Client', 0, 32),
            ]);
        }

        if (! isset($pteroUser['id'])) {
            throw new \RuntimeException('Panel user creation returned no id for '.$email.'.');
        }

        DB::transaction(function () use ($service, $pteroUser) {
            $service->update(['ptero_user_id' => (int) $pteroUser['id']]);

            // Remember the link on the site account too, so the next purchase
            // reuses the same panel user even if the email changed.
            if ((int) ($service->user->ptero_user_id ?? 0) !== (int) $pteroUser['id']) {
                $service->user->forceFill(['ptero_user_id' => (int) $pteroUser['id']])->save();
            }
        });

        // Retry safety: if a previous attempt already created the panel
        // server (e.g. the response was lost after creation), reuse it
        // instead of creating a duplicate.
        $created = $client->serverByExternalId((string) $service->id);

        // Remember which allocation is primary: build updates on the
        // panel require allocation.default, and the panel API does not
        // flag the primary allocation in its responses.
        $chosenAllocation = $merged['allocation_id'] ?? null;

        if (! $created) {
            $this->assertNodeCapacity($merged);

            $environment = $merged['environment'] ?? [];
            if (is_string($environment)) {
                $environment = json_decode($environment, true) ?: [];
            }

            // The panel egg is the source of truth for docker image,
            // startup and default variables. Fetch them live at
            // provisioning time (this panel version requires docker
            // image + startup in the create payload, so omitting them
            // is a 422). Legacy product-setting values are only a
            // fallback if the egg fetch fails.
            $eggDocker = null;
            $eggStartup = null;

            if (! empty($merged['nest_id']) && ! empty($merged['egg_id'])) {
                try {
                    $eggData = $client->egg((int) $merged['nest_id'], (int) $merged['egg_id']);
                    $eggDocker = $eggData['docker_image'] ?? $eggData['attributes']['docker_image'] ?? null;
                    $eggStartup = $eggData['startup'] ?? $eggData['attributes']['startup'] ?? null;
                    $eggVars = $eggData['relationships']['variables']['data'] ?? $eggData['variables'] ?? [];
                    foreach ($eggVars as $item) {
                        $v = $item['attributes'] ?? $item;
                        $envKey = $v['env_variable'] ?? null;
                        if ($envKey && ! array_key_exists($envKey, $environment)) {
                            $environment[$envKey] = $v['default_value'] ?? '';
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('Pterodactyl egg variables fetch failed: '.$e->getMessage());
                }
            }

            $payload = [
                'name' => substr((string) ($merged['server_name'] ?? 'Service-'.$service->id), 0, 191),
                'user' => (int) $pteroUser['id'],
                'egg' => (int) ($merged['egg_id'] ?? 0),
                'docker_image' => $eggDocker ?? $merged['docker_image'] ?? null,
                'startup' => $eggStartup ?? $merged['startup'] ?? null,
                'environment' => $environment,
                'external_id' => (string) $service->id,
                'limits' => [
                    'memory' => (int) ($merged['memory'] ?? 1024),
                    'swap' => (int) ($merged['swap'] ?? 0),
                    'disk' => (int) ($merged['disk'] ?? 5120),
                    'io' => (int) ($merged['io'] ?? 500),
                    'cpu' => (int) ($merged['cpu'] ?? 100),
                ],
                'feature_limits' => [
                    'databases' => (int) ($merged['databases'] ?? 0),
                    'allocations' => (int) ($merged['allocations'] ?? 0),
                    'backups' => (int) ($merged['backups'] ?? 0),
                ],
            ];

            if (! empty($merged['location_ids']) && empty($merged['allocation_id']) && empty($merged['node_id'])) {
                $payload['deploy'] = [
                    'locations' => array_map('intval', (array) $merged['location_ids']),
                    'dedicated_ip' => false,
                    'port_range' => [],
                ];
            } else {
                $payload['allocation'] = $this->allocationPayload($merged);
                $chosenAllocation = $payload['allocation']['default'] ?? $chosenAllocation;
            }

            $created = $client->createServer($payload);
        }

        if (! isset($created['id'])) {
            throw new \RuntimeException('Panel server creation returned no id.');
        }

        $extraProps = [
            'ptero_identifier' => $created['identifier'] ?? null,
            'ptero_uuid' => $created['uuid'] ?? null,
            'ptero_external_id' => (string) $service->id,
            'server_name' => $created['name'] ?? ($merged['server_name'] ?? 'Service-'.$service->id),
            'allocation_id' => $chosenAllocation ? (int) $chosenAllocation : null,
        ];

        try {
            $fetched = $client->server((int) $created['id'], ['allocations']);
            $allocs = $fetched['relationships']['allocations']['data'] ?? $fetched['allocations'] ?? [];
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
                    $extraProps['ip'] = $ip;
                    $extraProps['port'] = $port;
                    $extraProps['connection'] = $ip.':'.$port;
                }
                $chosenAllocation ??= $primary['id'] ?? null;
                $extraProps['allocation_id'] = $chosenAllocation ? (int) $chosenAllocation : null;
            }
        } catch (\Throwable) {
            // Panel allocations non-blocking
        }

        $service->update([
            'ptero_server_id' => (int) $created['id'],
            'properties' => array_merge($service->properties ?? [], $extraProps),
        ]);
    }

    /**
     * Find the panel user linked to this site account.
     * Prefers the stored panel ID (survives email changes on either side),
     * falls back to email lookup for accounts created before linking.
     * Never edits panel data and never creates a duplicate when an ID link
     * exists — a changed email is only logged for visibility.
     *
     * @return array<string, mixed>|null
     */
    protected function resolvePanelUser(PterodactylClient $client, Service $service): ?array
    {
        $siteUser = $service->user;
        $storedId = (int) ($service->ptero_user_id ?? $siteUser->ptero_user_id ?? 0);

        if ($storedId > 0) {
            try {
                $found = $client->user($storedId);
            } catch (\Throwable) {
                $found = null;
            }

            if (isset($found['id'])) {
                if (($found['email'] ?? null) !== $siteUser->email) {
                    Log::info('Panel user email differs from site email; keeping panel data untouched.', [
                        'service_id' => $service->id,
                        'user_id' => $siteUser->id,
                        'ptero_user_id' => $found['id'],
                    ]);
                }

                return $found;
            }
        }

        return $client->findUserByEmail($siteUser->email);
    }

    /** @param array<string, mixed> $merged */
    protected function allocationPayload(array $merged): array
    {
        if (! empty($merged['allocation_id'])) {
            return ['default' => (int) $merged['allocation_id']];
        }

        if (! empty($merged['node_id'])) {
            $free = $this->freeAllocationOnNode((int) $merged['node_id']);

            if ($free) {
                return ['default' => $free];
            }
        }

        throw new \RuntimeException('No allocation configured and no free allocation found. Set allocation_id or node_id.');
    }

    /**
     * Refuse to provision when the node cannot fit the plan.
     * Prevents overselling a full node (service stays pending for admin review).
     *
     * @param  array<string, mixed>  $merged
     */
    protected function assertNodeCapacity(array $merged): void
    {
        if (empty($merged['node_id'])) {
            return;
        }

        try {
            $node = (new PterodactylClient)->node((int) $merged['node_id']);
        } catch (\Throwable) {
            return; // Panel unreachable — creation will surface its own error.
        }

        $needMemory = (int) ($merged['memory'] ?? 0);
        $needDisk = (int) ($merged['disk'] ?? 0);
        $allocated = $node['allocated_resources'] ?? [];

        $freeMemory = (int) ($node['memory'] ?? PHP_INT_MAX) - (int) ($allocated['memory'] ?? 0);
        $freeDisk = (int) ($node['disk'] ?? PHP_INT_MAX) - (int) ($allocated['disk'] ?? 0);

        if ($needMemory > $freeMemory || $needDisk > $freeDisk) {
            throw new \RuntimeException(
                'Node '.($node['name'] ?? $merged['node_id']).' is full ('.$freeMemory.'MB RAM / '.$freeDisk.'MB disk free). Free resources or pick another node.'
            );
        }
    }

    protected function freeAllocationOnNode(int $nodeId): ?int
    {
        foreach ((new PterodactylClient)->nodeAllocations($nodeId) as $item) {
            $a = $item['attributes'] ?? $item;

            if (empty($a['assigned'])) {
                return (int) $a['id'];
            }
        }

        return null;
    }

    /**
     * Resolve the panel server id for a service.
     * Prefers the stored id, falls back to external_id lookup (service id,
     * like Paymenter) and heals the stored id + uuid when found.
     * Never touches user data.
     */
    protected function resolveServerId(Service $service): int
    {
        if ($service->ptero_server_id) {
            return (int) $service->ptero_server_id;
        }

        $found = $this->client()->serverByExternalId((string) $service->id);

        if ($found) {
            $service->update([
                'ptero_server_id' => (int) $found['id'],
                'properties' => array_merge($service->properties ?? [], [
                    'ptero_identifier' => $found['identifier'] ?? null,
                    'ptero_uuid' => $found['uuid'] ?? null,
                ]),
            ]);

            return (int) $found['id'];
        }

        abort(422, 'No panel server linked.');
    }

    public function suspendServer(Service $service, array $settings, array $properties): void
    {
        $this->client()->suspend($this->resolveServerId($service));
    }

    public function unsuspendServer(Service $service, array $settings, array $properties): void
    {
        $this->client()->unsuspend($this->resolveServerId($service));
    }

    public function terminateServer(Service $service, array $settings, array $properties): void
    {
        if (! $service->ptero_server_id) {
            $found = $this->client()->serverByExternalId((string) $service->id);

            if (! $found) {
                return;
            }

            $service->update([
                'ptero_server_id' => (int) $found['id'],
                'properties' => array_merge($service->properties ?? [], [
                    'ptero_identifier' => $found['identifier'] ?? null,
                    'ptero_uuid' => $found['uuid'] ?? null,
                ]),
            ]);
        }

        $this->client()->deleteServer((int) $service->ptero_server_id);
    }

    public function upgradeServer(Service $service, array $settings, array $properties): void
    {
        $serverId = $this->resolveServerId($service);
        $merged = array_merge($settings, $properties);

        // The panel's build update requires allocation.default (the
        // current primary allocation) — omitting it is a 422. Servers
        // provisioned before allocation_id was stored fall back to
        // asking the panel, and the result is persisted for next time.
        $allocationId = $merged['allocation_id'] ?? null;

        if (empty($allocationId)) {
            try {
                $fetched = $this->client()->server($serverId, ['allocations']);
                $allocs = $fetched['relationships']['allocations']['data'] ?? $fetched['allocations'] ?? [];

                foreach ($allocs as $item) {
                    $a = $item['attributes'] ?? $item;
                    if (! empty($a['is_default'])) {
                        $allocationId = $a['id'] ?? null;
                        break;
                    }
                }

                if (empty($allocationId) && ! empty($allocs[0])) {
                    $allocationId = ($allocs[0]['attributes'] ?? $allocs[0])['id'] ?? null;
                }
            } catch (\Throwable) {
                // Fall through: the build update will surface the panel's error.
            }

            if (! empty($allocationId)) {
                $service->update([
                    'properties' => array_merge($service->properties ?? [], ['allocation_id' => (int) $allocationId]),
                ]);
            }
        }

        $build = [
            'memory' => (int) ($merged['memory'] ?? 1024),
            'swap' => (int) ($merged['swap'] ?? 0),
            'disk' => (int) ($merged['disk'] ?? 5120),
            'io' => (int) ($merged['io'] ?? 500),
            'cpu' => (int) ($merged['cpu'] ?? 100),
            'feature_limits' => [
                'databases' => (int) ($merged['databases'] ?? 0),
                'allocations' => (int) ($merged['allocations'] ?? 0),
                'backups' => (int) ($merged['backups'] ?? 0),
            ],
        ];

        if (! empty($allocationId)) {
            $build['allocation'] = ['default' => (int) $allocationId];
        }

        $this->client()->updateBuild($serverId, $build);
    }

    public function loginUrl(Service $service, array $settings, array $properties): ?string
    {
        $url = ServerManagerConfig::get('url');

        if (! $url) {
            return null;
        }

        $base = rtrim($url, '/');
        $identifier = $properties['ptero_identifier'] ?? $service->properties['ptero_identifier'] ?? null;

        // Deep link straight to the server (Paymenter-style), fallback to panel root.
        return $identifier ? $base.'/server/'.$identifier : $base;
    }

    public function powerAction(Service $service, string $signal): bool
    {
        $serverId = $this->resolveServerId($service);
        $identifier = $service->properties['ptero_identifier'] ?? null;

        if (! $identifier) {
            $panelServer = $this->client()->server($serverId);
            $identifier = $panelServer['identifier'] ?? null;
            if ($identifier) {
                $service->update([
                    'properties' => array_merge($service->properties ?? [], ['ptero_identifier' => $identifier]),
                ]);
            }
        }

        if (! $identifier) {
            throw new \RuntimeException('Server identifier not found on panel.');
        }

        return $this->client()->power($identifier, $signal);
    }

    public function nodeStatus(): array
    {
        $out = [];

        foreach ($this->client()->nodes() as $item) {
            $a = $item['attributes'] ?? $item;
            $out[] = [
                'node' => $a['name'] ?? ('#'.($a['id'] ?? '?')),
                'online' => ! ($a['maintenance_mode'] ?? false),
                'detail' => $a['fqdn'] ?? null,
            ];
        }

        return $out;
    }

    /** @return array{ok: bool, message: string} */
    public function testConnection(): array
    {
        try {
            $options = $this->fetchOptions();
            $nests = count($options['nests'] ?? []);
            $nodes = count($options['nodes'] ?? []);

            $message = "Connected: {$nests} nest(s), {$nodes} node(s) found.";

            if ((string) ServerManagerConfig::get('client_key') === '') {
                $message .= ' Note: power controls need a Client API key (optional field).';
            }

            return ['ok' => true, 'message' => $message];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Panel error: '.$e->getMessage()];
        }
    }
}
