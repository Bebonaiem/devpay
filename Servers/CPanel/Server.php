<?php

namespace Servers\CPanel;

use App\Contracts\GameServer;
use App\Models\Service;
use App\Models\User;
use App\Traits\InstanceConfigurable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * cPanel / WHM driver using WHM API v1 tokens.
 */
class Server implements GameServer
{
    use InstanceConfigurable;

    protected string $cfgKind = 'server';

    protected string $cfgSlug = 'cpanel';

    public function slug(): string
    {
        return 'cpanel';
    }

    protected function client()
    {
        $url = rtrim((string) $this->cfg('url'), '/');
        $user = (string) $this->cfg('username');
        $token = (string) $this->cfg('api_token');

        if ($url === '' || $user === '' || $token === '') {
            throw new \RuntimeException('cPanel / WHM is not configured.');
        }

        return Http::baseUrl($url.'/json-api')
            ->withHeaders(['Authorization' => "whm {$user}:{$token}"])
            ->acceptJson()
            ->timeout(15);
    }

    public function fetchOptions(): array
    {
        $pkgs = $this->client()->get('/listpkgs', ['api.version' => 1])->throw()->json('data.pkg', []);

        return [
            'packages' => array_map(fn ($p) => ['id' => $p['name'], 'name' => $p['name']], (array) $pkgs),
        ];
    }

    public function createServer(Service $service, array $settings, array $properties): void
    {
        $domain = trim((string) ($properties['domain'] ?? $properties['server_name'] ?? ''));
        if ($domain === '') {
            throw new \RuntimeException('Domain is required to provision a cPanel account.');
        }

        $username = substr(Str::slug(strtok($domain, '.') ?: 'acct', ''), 0, 8).$service->id;
        $password = Str::password(16);

        $response = $this->client()->get('/createacct', [
            'api.version' => 1,
            'username' => substr($username, 0, 16),
            'domain' => $domain,
            'plan' => (string) ($settings['package'] ?? 'default'),
            'contactemail' => (string) $service->user->email,
            'password' => $password,
        ])->throw()->json();

        if ((int) ($response['metadata']['result'] ?? 0) !== 1) {
            throw new \RuntimeException((string) ($response['metadata']['reason'] ?? 'cPanel createacct failed.'));
        }

        $service->update([
            'properties' => array_merge($service->properties ?? [], [
                'cpanel_username' => substr($username, 0, 16),
                'domain' => $domain,
            ]),
        ]);
    }

    public function suspendServer(Service $service, array $settings, array $properties): void
    {
        $user = (string) ($properties['cpanel_username'] ?? '');
        if ($user !== '') {
            $this->client()->get('/suspendacct', ['api.version' => 1, 'user' => $user, 'reason' => 'Unpaid invoice'])->throw();
        }
    }

    public function unsuspendServer(Service $service, array $settings, array $properties): void
    {
        $user = (string) ($properties['cpanel_username'] ?? '');
        if ($user !== '') {
            $this->client()->get('/unsuspendacct', ['api.version' => 1, 'user' => $user])->throw();
        }
    }

    public function terminateServer(Service $service, array $settings, array $properties): void
    {
        $user = (string) ($properties['cpanel_username'] ?? '');
        if ($user !== '') {
            $this->client()->get('/removeacct', ['api.version' => 1, 'username' => $user])->throw();
        }
    }

    public function upgradeServer(Service $service, array $settings, array $properties): void
    {
        $user = (string) ($properties['cpanel_username'] ?? '');
        if ($user !== '' && ! empty($settings['package'])) {
            $this->client()->get('/changepackage', [
                'api.version' => 1,
                'user' => $user,
                'pkg' => (string) $settings['package'],
            ])->throw();
        }
    }

    public function transferServer(Service $service, User $newOwner, array $settings, array $properties): void {}

    public function renameServer(Service $service, string $name, array $settings, array $properties): void {}

    public function loginUrl(Service $service, array $settings, array $properties): ?string
    {
        $url = rtrim((string) $this->cfg('url'), '/');

        return $url !== '' ? preg_replace('/:2087$/', ':2083', $url) : null;
    }

    public function nodeStatus(): array
    {
        $ok = $this->client()->get('/version', ['api.version' => 1])->successful();

        return [['name' => 'WHM', 'online' => $ok]];
    }

    public function testConnection(): array
    {
        try {
            $ver = (string) $this->client()->get('/version', ['api.version' => 1])->throw()->json('data.version', 'unknown');

            return ['ok' => true, 'message' => 'Connected — WHM '.$ver];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function powerAction(Service $service, string $signal): bool
    {
        return false;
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
            ['name' => 'package', 'label' => 'WHM Package Name', 'type' => 'text', 'required' => true],
        ];
    }

    public function getServiceActions(Service $service): array
    {
        return [];
    }
}
