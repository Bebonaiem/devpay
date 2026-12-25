<?php

namespace Servers\Pterodactyl;

use App\Contracts\GameServer;
use App\Models\Service;
use App\Models\User;
use App\Services\Pterodactyl\PterodactylClient;
use App\Traits\InstanceConfigurable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pterodactyl panel driver: provisioning + lifecycle + discovery.
 * Product settings keys are defined by getProductConfig() below
 * (nest/egg/node/locations, limits, port_array/port_range,
 * dedicated_ip, skip_scripts, start_on_completion, oom_killer,
 * cpu_pinning). Docker image + startup always come from the panel
 * egg at provisioning time, never from product settings.
 */
class Server implements GameServer
{
    use InstanceConfigurable;

    protected string $cfgKind = 'server';

    protected function client(): PterodactylClient
    {
        return new PterodactylClient($this->cfg('url'), $this->cfg('key'), $this->cfg('client_key'));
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

    /**
     * Product-form fields for this driver (Paymenter-style getProductConfig).
     * Options are fetched live from the panel; a list that fails to load
     * renders empty instead of breaking the whole form.
     *
     * @param  array<string, mixed>  $values  current settings values
     * @return array<int, array<string, mixed>>
     */
    public function getProductConfig(array $values = []): array
    {
        $client = $this->client();

        $options = function (callable $fetch) {
            try {
                return collect($fetch())
                    ->map(fn ($i) => $i['attributes'] ?? $i)
                    ->map(fn ($a) => [(int) ($a['id'] ?? 0), (string) ($a['short'] ?? $a['name'] ?? ('#'.($a['id'] ?? '?')))])
                    ->filter(fn ($pair) => $pair[0] > 0)
                    ->mapWithKeys(fn ($pair) => [$pair[0] => $pair[1]])
                    ->all();
            } catch (\Throwable) {
                return [];
            }
        };

        $nests = $options(fn () => $client->nests());
        $nodes = $options(fn () => $client->nodes());
        $locations = $options(fn () => $client->locations());

        $eggs = [];
        if (! empty($values['nest_id'])) {
            try {
                $eggs = collect($this->eggsForNest((int) $values['nest_id']))
                    ->mapWithKeys(fn ($egg) => [(int) $egg['id'] => (string) $egg['name']])
                    ->all();
            } catch (\Throwable) {
                $eggs = [];
            }
        }

        $usingPortArray = isset($values['port_array']) && $values['port_array'] !== '';

        return array_values(array_filter([
            [
                'name' => 'location_ids',
                'label' => 'Location(s)',
                'type' => 'select',
                'multiple' => true,
                'description' => 'Location(s) where the server will be installed',
                'options' => $locations,
            ],
            [
                'name' => 'node_id',
                'label' => 'Node',
                'type' => 'select',
                'description' => 'Fill in to install the server on a specific node',
                'options' => $nodes,
            ],
            $nests !== [] ? [
                'name' => 'nest_id',
                'label' => 'Nest ID',
                'type' => 'select',
                'description' => 'Nest ID to fetch the eggs from',
                'required' => true,
                'live' => true,
                'options' => $nests,
            ] : null,
            [
                'name' => 'egg_id',
                'label' => 'Egg ID',
                'type' => 'select',
                'required' => true,
                'options' => $eggs,
            ],
            ['name' => 'memory', 'label' => 'Memory', 'type' => 'number', 'suffix' => 'MiB', 'required' => true, 'min_value' => 0, 'default' => 1024, 'description' => 'Set to 0 for unlimited'],
            ['name' => 'swap', 'label' => 'Swap', 'type' => 'number', 'suffix' => 'MiB', 'required' => true, 'min_value' => -1, 'default' => 0, 'description' => 'Set to -1 for unlimited, or to 0 to disable swap'],
            ['name' => 'disk', 'label' => 'Disk', 'type' => 'number', 'suffix' => 'MiB', 'required' => true, 'min_value' => 0, 'default' => 5120, 'description' => 'Set to 0 for unlimited'],
            ['name' => 'io', 'label' => 'IO Weight', 'type' => 'number', 'required' => true, 'default' => 500, 'min_value' => 10, 'max_value' => 1000, 'description' => 'The IO Weight is the priority given to this server for disk access.'],
            ['name' => 'cpu', 'label' => 'CPU Limit', 'type' => 'number', 'suffix' => '%', 'required' => true, 'min_value' => 0, 'default' => 100, 'description' => 'Set to 0 for unlimited'],
            ['name' => 'cpu_pinning', 'label' => 'CPU Pinning', 'type' => 'text', 'description' => 'Leave empty for no pinning. Used to specify what threads should be used. Example: 0,2-4,5,6', 'validation' => 'regex:/^[0-9]+(?:-[0-9]+)?(?:,[0-9]+(?:-[0-9]+)?)*$/'],
            ['name' => 'databases', 'label' => 'Databases', 'type' => 'number', 'required' => true, 'min_value' => 0, 'default' => 0],
            ['name' => 'backups', 'label' => 'Backups', 'type' => 'number', 'required' => true, 'min_value' => 0, 'default' => 0],
            ['name' => 'allocations', 'label' => 'Additional allocations', 'type' => 'number', 'required' => true, 'min_value' => 0, 'default' => 0, 'description' => 'Extra allocations beyond the primary port (see Port array).'],
            ['name' => 'port_array', 'label' => 'Port array', 'type' => 'text', 'live' => true, 'validation' => 'json', 'description' => 'JSON mapping egg variables to ports, e.g. {"SERVER_PORT": 7777, "QUERY_PORT": 27015}. Leave empty to auto-assign.'],
            ['name' => 'port_range', 'label' => 'Port ranges', 'type' => 'text', 'description' => 'Comma-separated ports or ranges for auto-deployment, e.g. 25565-25580, 25590.', 'disabled' => $usingPortArray],
            ['name' => 'dedicated_ip', 'label' => 'Dedicated IP', 'type' => 'checkbox', 'description' => 'Assigns the server an allocation whose IP is not being used by any other server.', 'disabled' => $usingPortArray],
            ['name' => 'skip_scripts', 'label' => 'Skip egg install script', 'type' => 'checkbox', 'description' => 'If the selected egg has an install script attached to it, the script will run during the install. If you would like to skip this step, check this box.'],
            ['name' => 'start_on_completion', 'label' => 'Start on completion', 'type' => 'checkbox', 'description' => 'Start server automatically after installation.'],
            ['name' => 'oom_killer', 'label' => 'Enable OOM Killer', 'type' => 'checkbox', 'description' => 'Terminates the server if it breaches the memory limits. Enabling OOM killer may cause server processes to exit unexpectedly.'],
        ]));
    }

    /**
     * Customer-facing actions for the service page (Paymenter-style getActions).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getServiceActions(Service $service): array
    {
        $actions = [];

        $url = $this->loginUrl($service, $service->product->settings ?? [], $service->properties ?? []);

        if ($url) {
            $actions[] = ['type' => 'button', 'label' => 'Open control panel', 'url' => $url, 'icon' => 'monitor'];
        }

        $identifier = $service->properties['ptero_identifier'] ?? null;

        if ($service->isActive() && ($service->ptero_server_id || $identifier)) {
            $actions[] = ['type' => 'power', 'label' => 'Start', 'signal' => 'start', 'icon' => 'play'];
            $actions[] = ['type' => 'power', 'label' => 'Restart', 'signal' => 'restart', 'icon' => 'restart'];
            $actions[] = ['type' => 'power', 'label' => 'Stop', 'signal' => 'stop', 'icon' => 'stop', 'danger' => true];
        }

        return $actions;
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
        // instead of creating a duplicate — but verify ownership and that
        // no other local service on this instance already owns it.
        $created = $client->serverByExternalId((string) $service->id);

        if ($created && isset($created['id'])) {
            $ownerMatches = (int) ($created['user'] ?? 0) === (int) $pteroUser['id'];
            $claimedElsewhere = Service::query()
                ->where('ptero_server_id', (int) $created['id'])
                ->where('id', '!=', $service->id)
                ->where(function ($q) use ($service) {
                    if ($service->server_instance_id === null) {
                        $q->whereNull('server_instance_id');
                    } else {
                        $q->where('server_instance_id', $service->server_instance_id);
                    }
                })
                ->exists();

            if (! $ownerMatches || $claimedElsewhere) {
                Log::warning('Refusing to adopt Pterodactyl server with external_id collision', [
                    'service_id' => $service->id,
                    'ptero_server_id' => $created['id'],
                    'expected_user' => $pteroUser['id'],
                    'actual_user' => $created['user'] ?? null,
                    'claimed_elsewhere' => $claimedElsewhere,
                ]);
                throw new \RuntimeException('Panel already has a different server with external_id '.$service->id.'.');
            }
        }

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

            $deployment = $this->resolveDeployment($merged, $environment);
            $environment = $deployment['environment'];

            $payload = [
                'name' => substr((string) ($merged['server_name'] ?? 'Service-'.$service->id), 0, 191),
                'user' => (int) $pteroUser['id'],
                'egg' => (int) ($merged['egg_id'] ?? 0),
                'docker_image' => $eggDocker ?? $merged['docker_image'] ?? null,
                'startup' => $eggStartup ?? $merged['startup'] ?? null,
                'environment' => $environment,
                'external_id' => (string) $service->id,
                'skip_scripts' => (bool) ($merged['skip_scripts'] ?? false),
                'oom_disabled' => ! ($merged['oom_killer'] ?? false),
                'start_on_completion' => (bool) ($merged['start_on_completion'] ?? false),
                'limits' => [
                    'memory' => (int) ($merged['memory'] ?? 1024),
                    'swap' => (int) ($merged['swap'] ?? 0),
                    'disk' => (int) ($merged['disk'] ?? 5120),
                    'io' => (int) ($merged['io'] ?? 500),
                    'cpu' => (int) ($merged['cpu'] ?? 100),
                    'threads' => ! empty($merged['cpu_pinning']) ? (string) $merged['cpu_pinning'] : null,
                ],
                'feature_limits' => [
                    'databases' => (int) ($merged['databases'] ?? 0),
                    'allocations' => $deployment['needed'] + (int) ($merged['allocations'] ?? 0),
                    'backups' => (int) ($merged['backups'] ?? 0),
                ],
            ];

            if ($deployment['deploy']) {
                $payload['deploy'] = $deployment['deploy'];
            } else {
                $payload['allocation'] = $deployment['allocation'];
                $chosenAllocation = $deployment['allocation']['default'] ?? $chosenAllocation;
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
    /**
     * Find (or create) the panel user for an arbitrary site user,
     * mirroring the provisioning-time resolution for service owners.
     *
     * @return array<string, mixed>
     */
    protected function resolvePanelUserFor(PterodactylClient $client, User $user): array
    {
        $storedId = (int) ($user->ptero_user_id ?? 0);

        if ($storedId > 0) {
            try {
                $found = $client->user($storedId);
            } catch (\Throwable) {
                $found = null;
            }

            if (isset($found['id']) && ($found['email'] ?? null) === $user->email) {
                return $found;
            }
        }

        $found = $client->findUserByEmail($user->email);

        if ($found && isset($found['id'])) {
            if ($storedId !== (int) $found['id']) {
                $user->forceFill(['ptero_user_id' => (int) $found['id']])->save();
            }

            return $found;
        }

        $suffix = (string) $user->id;
        $base = Str::slug(strtok($user->email, '@') ?: 'user') ?: 'user';
        $username = substr($base, 0, max(1, 32 - strlen($suffix))).$suffix;

        $created = $client->createUser([
            'email' => $user->email,
            'username' => $username,
            'first_name' => substr($user->first_name ?: $user->name, 0, 32),
            'last_name' => substr($user->last_name ?: 'Client', 0, 32),
        ]);

        $user->forceFill(['ptero_user_id' => (int) $created['id']])->save();

        return $created;
    }

    protected function resolvePanelUser(PterodactylClient $client, Service $service): ?array
    {
        $siteUser = $service->user;
        $serviceStoredId = (int) ($service->ptero_user_id ?? 0);
        $globalStoredId = (int) ($siteUser->ptero_user_id ?? 0);
        $storedId = $serviceStoredId > 0 ? $serviceStoredId : $globalStoredId;

        if ($storedId > 0) {
            try {
                $found = $client->user($storedId);
            } catch (\Throwable) {
                $found = null;
            }

            if (isset($found['id'])) {
                $emailMatches = strcasecmp((string) ($found['email'] ?? ''), (string) $siteUser->email) === 0;

                if ($emailMatches) {
                    return $found;
                }

                // Service-scoped IDs belong to this panel instance and survive
                // email changes; global user IDs may point to another instance.
                if ($serviceStoredId > 0) {
                    Log::info('Panel user email differs from site email; keeping panel data untouched.', [
                        'service_id' => $service->id,
                        'user_id' => $siteUser->id,
                        'ptero_user_id' => $found['id'],
                    ]);

                    return $found;
                }

                Log::warning('Ignoring global ptero_user_id whose panel email does not match site user.', [
                    'service_id' => $service->id,
                    'user_id' => $siteUser->id,
                    'ptero_user_id' => $found['id'],
                ]);
            }
        }

        return $client->findUserByEmail($siteUser->email);
    }

    /**
     * Decide how the panel should place this server: an explicit
     * allocation, a chosen node's first free allocation, explicit
     * ports per egg variable (port_array), or panel auto-deployment
     * across locations. Mirrors Paymenter's deployment resolution.
     *
     * @param  array<string, mixed>  $merged
     * @param  array<string, mixed>  $environment
     * @return array{allocation: ?array, deploy: ?array, environment: array, needed: int}
     */
    protected function resolveDeployment(array $merged, array $environment): array
    {
        $portArray = $this->parsePortArray($merged['port_array'] ?? null);

        if ($portArray !== null) {
            return $this->resolvePortArrayDeployment($merged, $environment, $portArray);
        }

        if (! empty($merged['allocation_id'])) {
            return [
                'allocation' => ['default' => (int) $merged['allocation_id']],
                'deploy' => null,
                'environment' => $environment,
                'needed' => 1,
            ];
        }

        if (! empty($merged['node_id'])) {
            $free = $this->freeAllocationOnNodeFull((int) $merged['node_id']);

            if (! $free) {
                throw new \RuntimeException('No available allocations found on the selected node.');
            }

            $environment['SERVER_PORT'] = $free['port'];

            return [
                'allocation' => ['default' => $free['id']],
                'deploy' => null,
                'environment' => $environment,
                'needed' => 1,
            ];
        }

        if (! empty($merged['location_ids'])) {
            return [
                'allocation' => null,
                'deploy' => [
                    'locations' => array_map('intval', (array) $merged['location_ids']),
                    'dedicated_ip' => (bool) ($merged['dedicated_ip'] ?? false),
                    'port_range' => $this->parsePortRange($merged['port_range'] ?? null),
                ],
                'environment' => $environment,
                'needed' => 1,
            ];
        }

        foreach ($this->client()->nodes() as $item) {
            $node = $item['attributes'] ?? $item;
            $free = isset($node['id']) ? $this->freeAllocationOnNodeFull((int) $node['id']) : null;

            if ($free) {
                $environment['SERVER_PORT'] = $free['port'];

                return [
                    'allocation' => ['default' => $free['id']],
                    'deploy' => null,
                    'environment' => $environment,
                    'needed' => 1,
                ];
            }
        }

        throw new \RuntimeException('No available allocations found. Select a node or locations for this product.');
    }

    /**
     * Assign concrete ports for a port_array mapping
     * ({"SERVER_PORT": 7777, "QUERY_PORT": 27015, "NONE": [7778]}).
     *
     * @param  array<string, mixed>  $merged
     * @param  array<string, mixed>  $environment
     * @param  array<string, mixed>  $portArray
     * @return array{allocation: ?array, deploy: ?array, environment: array, needed: int}
     */
    protected function resolvePortArrayDeployment(array $merged, array $environment, array $portArray): array
    {
        $needed = 0;
        foreach ($portArray as $value) {
            $needed += is_array($value) ? count($value) : 1;
        }

        $deployable = $this->deployableMap($merged);

        if (! empty($merged['node_id'])) {
            if (! isset($deployable[(int) $merged['node_id']])) {
                throw new \RuntimeException('Node is not suitable for deployment.');
            }
            $candidates = [$deployable[(int) $merged['node_id']]];
        } else {
            $candidates = array_values($deployable);
        }

        $available = null;
        $bestCount = 0;

        foreach ($candidates as $candidate) {
            $bestCount = max($bestCount, count($candidate));

            if (count($candidate) >= $needed) {
                $available = $candidate;
                break;
            }
        }

        if ($available === null) {
            throw new \RuntimeException("Not enough allocations found for deployment. Found: {$bestCount}, Required: {$needed}");
        }

        $assigned = [];

        foreach ($portArray as $key => $value) {
            foreach (is_array($value) ? $value : [$value] as $port) {
                $want = (int) $port;
                $allocation = collect($available)->firstWhere('port', $want)
                    ?? collect($available)->first(fn ($a) => $a['port'] > $want)
                    ?? $available[0] ?? null;

                if (! $allocation) {
                    throw new \RuntimeException('Could not find a port to assign');
                }

                $assigned[$key][] = $allocation;
                $available = array_values(array_filter($available, fn ($a) => $a['id'] !== $allocation['id']));
            }
        }

        foreach ($assigned as $key => $allocations) {
            if ($key !== 'NONE' && array_key_exists($key, $environment)) {
                $environment[$key] = $allocations[0]['port'];
            }
        }

        $additional = [];
        foreach ($assigned as $key => $allocations) {
            if ($key === 'SERVER_PORT') {
                continue;
            }
            foreach ($allocations as $allocation) {
                $additional[] = $allocation['id'];
            }
        }

        $default = $assigned['SERVER_PORT'][0]['id'] ?? $assigned[array_key_first($assigned)][0]['id'];

        return [
            'allocation' => ['default' => $default, 'additional' => $additional],
            'deploy' => null,
            'environment' => $environment,
            'needed' => $needed,
        ];
    }

    /**
     * Deployable nodes keyed by id, each with its unassigned allocations.
     *
     * @param  array<string, mixed>  $merged
     * @return array<int, array<int, array{id: int, port: int}>>
     */
    protected function deployableMap(array $merged): array
    {
        $items = $this->client()->deployableNodes([
            'memory' => (int) ($merged['memory'] ?? 0),
            'disk' => (int) ($merged['disk'] ?? 0),
            'location_ids' => $merged['location_ids'] ?? [],
        ]);

        $map = [];

        foreach ($items as $item) {
            $attrs = $item['attributes'] ?? $item;
            $allocations = $item['relationships']['allocations']['data'] ?? $attrs['relationships']['allocations']['data'] ?? [];

            $map[(int) ($attrs['id'] ?? 0)] = collect($allocations)
                ->map(fn ($i) => $i['attributes'] ?? $i)
                ->filter(fn ($a) => empty($a['assigned']))
                ->map(fn ($a) => ['id' => (int) $a['id'], 'port' => (int) $a['port']])
                ->values()
                ->all();
        }

        return $map;
    }

    /** @return array<string, mixed>|null */
    protected function parsePortArray(mixed $raw): ?array
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \RuntimeException('Invalid JSON in port array');
            }

            $raw = $decoded;
        }

        if (! is_array($raw)) {
            throw new \RuntimeException('Port array must be an array');
        }

        return $raw === [] ? null : $raw;
    }

    /** @return array<int, string> normalized port ranges, e.g. ["25565-25580", "25590"] */
    protected function parsePortRange(mixed $raw): array
    {
        if (is_array($raw)) {
            $parts = $raw;
        } elseif (is_string($raw) && trim($raw) !== '') {
            $parts = explode(',', $raw);
        } else {
            return [];
        }

        return array_values(array_filter(array_map(fn ($p) => trim((string) $p), $parts), fn ($p) => $p !== ''));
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
            $node = $this->client()->node((int) $merged['node_id']);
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
        $free = $this->freeAllocationOnNodeFull($nodeId);

        return $free['id'] ?? null;
    }

    /** @return array{id: int, port: int}|null */
    protected function freeAllocationOnNodeFull(int $nodeId): ?array
    {
        foreach ($this->client()->nodeAllocations($nodeId) as $item) {
            $a = $item['attributes'] ?? $item;

            if (empty($a['assigned'])) {
                return ['id' => (int) $a['id'], 'port' => (int) ($a['port'] ?? 0)];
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

    public function renameServer(Service $service, string $name, array $settings, array $properties): void
    {
        if (! $service->ptero_server_id) {
            return;
        }

        $client = $this->client();
        $ownerId = (int) ($service->ptero_user_id ?? $service->user->ptero_user_id ?? 0);

        if ($ownerId <= 0) {
            $panelUser = $this->resolvePanelUserFor($client, $service->user);
            $ownerId = (int) ($panelUser['id'] ?? 0);
        }

        if ($ownerId <= 0) {
            throw new \RuntimeException('Could not resolve panel owner for server rename.');
        }

        $client->updateServerDetails((int) $service->ptero_server_id, [
            'name' => Str::limit($name, 191, ''),
            'user' => $ownerId,
        ]);
    }

    public function transferServer(Service $service, User $newOwner, array $settings, array $properties): void
    {
        if (! $service->ptero_server_id) {
            return;
        }

        $client = $this->client();
        $panelUser = $this->resolvePanelUserFor($client, $newOwner);

        if (! isset($panelUser['id'])) {
            throw new \RuntimeException('Could not resolve panel user for '.$newOwner->email.'.');
        }

        // The panel details endpoint requires the current name plus
        // the new owner under the `user` key (422s verified live).
        $current = $client->server((int) $service->ptero_server_id);
        $name = $current['name'] ?? $service->properties['server_name'] ?? ('Service-'.$service->id);

        $client->updateServerDetails((int) $service->ptero_server_id, [
            'name' => $name,
            'user' => (int) $panelUser['id'],
        ]);
        $service->update(['ptero_user_id' => (int) $panelUser['id']]);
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

        $fetched = null;

        if (empty($allocationId)) {
            try {
                $fetched = $this->client()->server($serverId, ['allocations']);
                // The panel itself reports the primary allocation id.
                $allocationId = $fetched['allocation'] ?? null;
                $allocs = $fetched['relationships']['allocations']['data'] ?? $fetched['allocations'] ?? [];

                if (empty($allocationId)) {
                    foreach ($allocs as $item) {
                        $a = $item['attributes'] ?? $item;
                        if (! empty($a['is_default'])) {
                            $allocationId = $a['id'] ?? null;
                            break;
                        }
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
            'threads' => ! empty($merged['cpu_pinning']) ? (string) $merged['cpu_pinning'] : null,
            'feature_limits' => [
                'databases' => (int) ($merged['databases'] ?? 0),
                'allocations' => max(1, (int) ($merged['allocations'] ?? 0) + 1),
                'backups' => (int) ($merged['backups'] ?? 0),
            ],
        ];

        if (! empty($allocationId)) {
            // Raw allocation id, exactly as the panel reports it in the
            // server attributes (Paymenter-style). The nested
            // ['default' => id] shape is accepted on some panel
            // versions but 500s on others.
            $build['allocation'] = (int) $allocationId;
        }

        $this->client()->updateBuild($serverId, $build);

        // Second patch (Paymenter-style): sync egg/startup/environment,
        // preserving values already set on the live container.
        $this->patchStartupOnUpgrade($service, $merged, $serverId, $fetched);
    }

    /**
     * Apply egg/startup/environment changes from an upgrade without
     * clobbering variables the server already runs with.
     *
     * @param  array<string, mixed>  $merged
     * @param  array<string, mixed>|null  $fetched  panel server attributes when already fetched
     */
    protected function patchStartupOnUpgrade(Service $service, array $merged, int $serverId, ?array $fetched): void
    {
        if (empty($merged['egg_id'])) {
            return;
        }

        $fetched ??= $this->client()->server($serverId);
        $container = $fetched['container'] ?? [];
        $currentEnv = is_array($container['environment'] ?? null) ? $container['environment'] : [];

        $eggDocker = null;
        $eggStartup = null;
        $eggVars = [];

        if (! empty($merged['nest_id'])) {
            $eggData = $this->client()->egg((int) $merged['nest_id'], (int) $merged['egg_id']);
            $eggDocker = $eggData['docker_image'] ?? $eggData['attributes']['docker_image'] ?? null;
            $eggStartup = $eggData['startup'] ?? $eggData['attributes']['startup'] ?? null;
            $eggVars = $eggData['relationships']['variables']['data'] ?? $eggData['variables'] ?? [];
        }

        $environment = [];

        foreach ($eggVars as $item) {
            $v = $item['attributes'] ?? $item;
            $envKey = $v['env_variable'] ?? null;

            if (! $envKey) {
                continue;
            }

            $environment[$envKey] = $currentEnv[$envKey] ?? $merged[$envKey] ?? $v['default_value'] ?? '';
        }

        if ($environment === []) {
            $environment = $currentEnv;
        }

        $this->client()->updateStartup($serverId, [
            'environment' => $environment,
            'skip_scripts' => (bool) ($merged['skip_scripts'] ?? false),
            'oom_disabled' => ! ($merged['oom_killer'] ?? false),
            'egg' => (int) $merged['egg_id'],
            'image' => $container['image'] ?? $eggDocker ?? $merged['docker_image'] ?? null,
            'startup' => $container['startup_command'] ?? $merged['startup'] ?? $eggStartup,
        ]);
    }

    public function loginUrl(Service $service, array $settings, array $properties): ?string
    {
        $url = $this->cfg('url');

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

            if ((string) $this->cfg('client_key') === '') {
                $message .= ' Note: power controls need a Client API key (optional field).';
            }

            return ['ok' => true, 'message' => $message];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Panel error: '.$e->getMessage()];
        }
    }
}
