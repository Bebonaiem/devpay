<?php

namespace App\Services\Pterodactyl;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Minimal wrapper around the Pterodactyl Application API.
 * Credentials come from Admin → Servers → Pterodactyl (stored in settings).
 */
class PterodactylClient
{
    protected string $base;

    protected string $key;

    protected ?string $clientKey;

    public function __construct(?string $base = null, ?string $key = null, ?string $clientKey = null)
    {
        $this->base = rtrim($base ?? (string) ServerManagerConfig::get('url'), '/');
        $this->key = $key ?? (string) ServerManagerConfig::get('key');
        $this->clientKey = $clientKey;

        abort_if($this->base === '' || $this->key === '', 422, 'Pterodactyl is not configured.');
    }

    protected function client(bool $retry = true)
    {
        $pending = Http::withToken($this->key)
            ->acceptJson()
            ->asJson()
            ->timeout(10)
            ->connectTimeout(5);

        // Only retry safe/idempotent requests on transport errors, 429, or 5xx.
        return $retry ? $pending->retry(
            3,
            200,
            when: function (\Throwable $e): bool {
                if ($e instanceof ConnectionException) {
                    return true;
                }

                if ($e instanceof RequestException && $e->response !== null) {
                    $status = $e->response->status();

                    return $status === 429 || $status >= 500;
                }

                return false;
            },
            throw: false,
        ) : $pending;
    }

    protected function unwrap(Response $response): mixed
    {
        if ($response->failed()) {
            throw new \RuntimeException(
                'Pterodactyl API error '.$response->status().': '.$response->body()
            );
        }

        return $response->json('data', $response->json());
    }

    /** @return array<string, mixed> */
    protected function get(string $path, array $query = []): mixed
    {
        return $this->unwrap($this->client()->get($this->base.'/api/application'.$path, $query));
    }

    /** @return array<string, mixed> */
    protected function post(string $path, array $data = [], bool $retry = false): mixed
    {
        return $this->unwrap($this->client($retry)->post($this->base.'/api/application'.$path, $data));
    }

    /**
     * Fetch every page of a list endpoint (per_page capped at 100 by the
     * panel). Stops after the first page when the panel omits meta.
     *
     * @return array<int, mixed>
     */
    protected function getList(string $path, array $query = []): array
    {
        $items = [];
        $page = 1;

        do {
            $response = $this->client()->get($this->base.'/api/application'.$path, array_merge($query, ['per_page' => 100, 'page' => $page]));
            $this->unwrap($response);
            $items = array_merge($items, (array) ($response->json('data') ?? []));
            $pagination = $response->json('meta.pagination') ?? [];
            $current = (int) ($pagination['current_page'] ?? $page);
            $totalPages = (int) ($pagination['total_pages'] ?? $current);
            $page = $current + 1;
        } while ($current < $totalPages);

        return $items;
    }

    protected function patch(string $path, array $data = []): mixed
    {
        return $this->unwrap($this->client(false)->patch($this->base.'/api/application'.$path, $data));
    }

    protected function delete(string $path): void
    {
        $response = $this->client(false)->delete($this->base.'/api/application'.$path);

        if ($response->failed()) {
            throw new \RuntimeException('Pterodactyl API error '.$response->status().': '.$response->body());
        }
    }

    // -- Discovery (used by the admin product form) -------------------------

    public function nests(): array
    {
        return $this->getList('/nests');
    }

    public function eggs(int $nestId): array
    {
        return $this->getList("/nests/{$nestId}/eggs");
    }

    /**
     * @param  array<int, string>  $include
     * @return array<string, mixed>
     */
    public function egg(int $nestId, int $eggId, array $include = ['variables']): array
    {
        $query = $include !== [] ? ['include' => implode(',', $include)] : [];
        $found = $this->get("/nests/{$nestId}/eggs/{$eggId}", $query);

        if (isset($found['attributes']) && is_array($found['attributes'])) {
            $attrs = $found['attributes'];
            if (isset($found['relationships']) && ! isset($attrs['relationships'])) {
                $attrs['relationships'] = $found['relationships'];
            }

            return $attrs;
        }

        return is_array($found) ? $found : [];
    }

    public function nodes(): array
    {
        return $this->getList('/nodes');
    }

    public function node(int $nodeId): array
    {
        $found = $this->get("/nodes/{$nodeId}");

        return $found['attributes'] ?? $found;
    }

    public function nodeAllocations(int $nodeId): array
    {
        return $this->getList("/nodes/{$nodeId}/allocations");
    }

    public function locations(): array
    {
        return $this->getList('/locations');
    }

    // -- Users ---------------------------------------------------------------

    public function findUserByEmail(string $email): ?array
    {
        $result = $this->get('/users', ['filter[email]' => $email]);

        if (! is_array($result)) {
            return null;
        }

        // List response: data is a list. Single-resource fallback: attributes directly.
        if (isset($result['attributes']) && is_array($result['attributes'])) {
            return $result['attributes'];
        }

        $first = $result[0] ?? null;

        if (! is_array($first)) {
            return null;
        }

        return $first['attributes'] ?? $first;
    }

    /** @param array<string, mixed> $data */
    public function createUser(array $data): array
    {
        $created = $this->post('/users', $data, retry: false);

        return $created['attributes'] ?? $created;
    }

    public function user(int $id): array
    {
        $found = $this->get("/users/{$id}");

        return $found['attributes'] ?? $found;
    }

    /** @param array<string, mixed> $data */
    public function updateUser(int $id, array $data): array
    {
        $updated = $this->patch("/users/{$id}", $data);

        return $updated['attributes'] ?? $updated;
    }

    // -- Servers --------------------------------------------------------------

    /** @param array<string, mixed> $data */
    public function createServer(array $data): array
    {
        $created = $this->post('/servers', $data, retry: false);

        return $created['attributes'] ?? $created;
    }

    /**
     * @param  array<int, string>  $include
     * @return array<string, mixed>
     */
    public function server(int $id, array $include = []): array
    {
        $query = $include !== [] ? ['include' => implode(',', $include)] : [];
        $found = $this->get("/servers/{$id}", $query);

        if (isset($found['attributes']) && is_array($found['attributes'])) {
            $attrs = $found['attributes'];
            if (isset($found['relationships']) && ! isset($attrs['relationships'])) {
                $attrs['relationships'] = $found['relationships'];
            }

            return $attrs;
        }

        return is_array($found) ? $found : [];
    }

    /**
     * Find a panel server by the external_id we set at creation (service id).
     * Returns null only when the panel reports 404; other transport/auth
     * errors are rethrown so callers never mistake an outage for "missing".
     */
    public function serverByExternalId(string $externalId): ?array
    {
        $response = $this->client()->get($this->base.'/api/application/servers/external/'.rawurlencode($externalId));

        if ($response->status() === 404) {
            return null;
        }

        $found = $this->unwrap($response);

        if (! is_array($found)) {
            return null;
        }

        $attrs = $found['attributes'] ?? $found;

        return isset($attrs['id']) ? $attrs : null;
    }

    public function suspend(int $id): void
    {
        $this->post("/servers/{$id}/suspend");
    }

    public function unsuspend(int $id): void
    {
        $this->post("/servers/{$id}/unsuspend");
    }

    public function reinstall(int $id): void
    {
        $this->post("/servers/{$id}/reinstall");
    }

    public function deleteServer(int $id): void
    {
        $this->delete("/servers/{$id}");
    }

    /** @param array<string, mixed> $build e.g. ['memory' => 2048, 'cpu' => 100, 'disk' => 10240] */
    public function updateBuild(int $id, array $build): void
    {
        $this->patch("/servers/{$id}/build", $build);
    }

    /** @param array<string, mixed> $startup e.g. ['environment' => [...], 'egg' => 2, 'image' => '...', 'startup' => '...'] */
    public function updateStartup(int $id, array $startup): void
    {
        $this->patch("/servers/{$id}/startup", $startup);
    }

    /** @param array<string, mixed> $details e.g. ['name' => 'My Server', 'user' => 42] */
    public function updateServerDetails(int $id, array $details): void
    {
        $this->patch("/servers/{$id}/details", $details);
    }

    /**
     * Nodes that can fit the given resources, with their allocations.
     *
     * @param  array<string, mixed>  $params  memory, disk, location_ids, include
     * @return array<int, mixed> raw list items (attributes + relationships)
     */
    public function deployableNodes(array $params): array
    {
        $query = [];

        if (isset($params['memory'])) {
            $query['memory'] = (int) $params['memory'];
        }
        if (isset($params['disk'])) {
            $query['disk'] = (int) $params['disk'];
        }
        if (! empty($params['location_ids'])) {
            $query['location_ids'] = array_map('intval', (array) $params['location_ids']);
        }
        $query['include'] = 'allocations';

        $found = $this->get('/nodes/deployable', $query);

        return is_array($found) ? $found : [];
    }

    /**
     * Send a power signal to a server (start, stop, restart, kill).
     * The client API refuses application keys outright (403), so a
     * configured client_key is mandatory — fail fast with guidance
     * instead of firing a request that is guaranteed to be rejected.
     */
    public function power(string $serverIdentifier, string $signal): bool
    {
        $clientKey = (string) ($this->clientKey ?? ServerManagerConfig::get('client_key'));

        if ($clientKey === '') {
            throw new \RuntimeException('Power controls require the panel Client API key. Add it under Servers → Pterodactyl → Client API Key.');
        }

        $token = $clientKey;

        $response = Http::withToken($token)
            ->acceptJson()
            ->asJson()
            ->timeout(10)
            ->post($this->base.'/api/client/servers/'.$serverIdentifier.'/power', [
                'signal' => $signal,
            ]);

        if ($response->failed()) {
            throw new \RuntimeException(
                'Pterodactyl power error '.$response->status().': '.$response->body()
            );
        }

        return true;
    }
}
