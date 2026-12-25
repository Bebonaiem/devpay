<?php

namespace Tests\Feature;

use App\Jobs\Server\CreateJob;
use App\Models\Product;
use App\Models\ServerInstance;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Services\ProvisioningService;
use App\Services\ServerManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PterodactylDriverTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        Setting::set('server.pterodactyl.url', 'https://panel.test');
        Setting::set('server.pterodactyl.key', 'ptla_fake');
        Setting::set('server.pterodactyl.enabled', '1');

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');

        $this->product = Product::query()->create([
            'slug' => 'mc', 'name' => ['ar' => 'ماين كرافت', 'en' => 'Minecraft'],
            'server_type' => 'pterodactyl', 'active' => true,
            'settings' => ['nest_id' => 1, 'egg_id' => 3, 'node_id' => 2, 'memory' => 1024, 'cpu' => 100, 'disk' => 5120],
        ]);
        $this->product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        Http::fake(function ($request) {
            // Match on path only — the client appends ?per_page=... queries.
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $method = $request->method();

            if ($method === 'GET' && str_contains($path, '/users')) {
                return Http::response(['data' => []], 200);
            }

            if ($method === 'POST' && str_ends_with($path, '/users')) {
                return Http::response(['data' => ['attributes' => ['id' => 5, 'email' => 'client@test.com']]], 201);
            }

            if ($method === 'GET' && str_contains($path, '/allocations')) {
                return Http::response(['data' => [
                    ['attributes' => ['id' => 9, 'assigned' => false]],
                ]], 200);
            }

            if ($method === 'GET' && preg_match('#/nests/\d+/eggs/\d+$#', $path)) {
                return Http::response(['data' => ['attributes' => [
                    'id' => 3, 'name' => 'Paper',
                    'docker_image' => 'ghcr.io/img', 'startup' => 'java -jar server.jar',
                    'relationships' => ['variables' => ['data' => [
                        ['attributes' => ['env_variable' => 'SERVER_PORT', 'default_value' => '']],
                        ['attributes' => ['env_variable' => 'QUERY_PORT', 'default_value' => '']],
                        ['attributes' => ['env_variable' => 'FOO', 'default_value' => 'default-foo']],
                    ]]],
                ]]], 200);
            }

            if ($method === 'GET' && str_ends_with($path, '/nodes/deployable')) {
                return Http::response(['data' => [[
                    'attributes' => ['id' => 2, 'name' => 'Node 1'],
                    'relationships' => ['allocations' => ['data' => [
                        ['attributes' => ['id' => 7, 'ip' => '1.2.3.4', 'port' => 25580, 'assigned' => false]],
                        ['attributes' => ['id' => 8, 'ip' => '1.2.3.4', 'port' => 25581, 'assigned' => false]],
                        ['attributes' => ['id' => 9, 'ip' => '1.2.3.4', 'port' => 25582, 'assigned' => true]],
                    ]]],
                ]]], 200);
            }

            if ($method === 'GET' && preg_match('#/servers/\d+$#', $path)) {
                return Http::response(['data' => ['attributes' => [
                    'id' => 42, 'allocation' => 7,
                    'container' => [
                        'image' => 'ghcr.io/img',
                        'startup_command' => 'java -jar server.jar',
                        'environment' => ['SERVER_PORT' => '25565', 'FOO' => 'bar'],
                    ],
                ]]], 200);
            }

            if ($method === 'GET' && str_contains($path, '/eggs')) {
                return Http::response(['data' => [
                    ['attributes' => ['id' => 3, 'name' => 'Paper', 'docker_image' => 'ghcr.io/img', 'startup' => 'java -jar server.jar']],
                ]], 200);
            }

            if ($method === 'GET' && str_contains($path, '/nests')) {
                return Http::response(['data' => [
                    ['attributes' => ['id' => 1, 'name' => 'Minecraft']],
                ]], 200);
            }

            if ($method === 'GET' && str_ends_with($path, '/nodes')) {
                return Http::response(['data' => [
                    ['attributes' => ['id' => 2, 'name' => 'Node 1', 'maintenance_mode' => false]],
                ]], 200);
            }

            if ($method === 'GET' && str_contains($path, '/locations')) {
                return Http::response(['data' => []], 200);
            }

            if ($method === 'POST' && str_ends_with($path, '/servers')) {
                // Assert the provisioning payload carries our limits
                // (allocation shape varies by deployment mode and is
                // asserted in the dedicated tests below).
                $this->assertEquals(1024, $request->data()['limits']['memory'] ?? null);

                if (isset($request->data()['allocation']['default'])) {
                    $this->assertIsInt($request->data()['allocation']['default']);
                }

                return Http::response(['data' => ['attributes' => ['id' => 42, 'identifier' => 'abc123']]], 201);
            }

            if (str_contains($path, '/suspend') || str_contains($path, '/unsuspend')) {
                return Http::response(null, 204);
            }

            if ($method === 'DELETE') {
                return Http::response(null, 204);
            }

            if ($method === 'PATCH') {
                return Http::response(['data' => ['attributes' => ['id' => 42]]], 200);
            }

            return Http::response(['data' => []], 200);
        });
    }

    protected function makeService(): Service
    {
        return Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $this->product->id,
            'cycle' => 'monthly',
            'status' => Service::STATUS_PENDING,
            'server_type' => 'pterodactyl',
            'properties' => array_merge($this->product->settings, ['server_name' => 'MyServer']),
            'expires_at' => now()->addMonth(),
        ]);
    }

    public function test_full_lifecycle_against_fake_panel(): void
    {
        $provisioning = app(ProvisioningService::class);
        $service = $this->makeService();

        $provisioning->createServer($service);
        $fresh = $service->fresh();
        $this->assertEquals(Service::STATUS_ACTIVE, $fresh->status);
        $this->assertEquals(42, $fresh->ptero_server_id);
        $this->assertEquals(5, $fresh->ptero_user_id);

        // Docker image + startup come from the panel egg at create
        // time (real panels reject the create call without them).
        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/servers')
                && ($request->data()['docker_image'] ?? null) === 'ghcr.io/img'
                && ($request->data()['startup'] ?? null) === 'java -jar server.jar';
        });

        $provisioning->suspendServer($fresh);
        $this->assertEquals(Service::STATUS_SUSPENDED, $fresh->fresh()->status);

        $provisioning->unsuspendServer($fresh->fresh());
        $this->assertEquals(Service::STATUS_ACTIVE, $fresh->fresh()->status);

        $provisioning->terminateServer($fresh->fresh());
        $this->assertEquals(Service::STATUS_TERMINATED, $fresh->fresh()->status);
    }

    public function test_upgrade_patches_build(): void
    {
        $provisioning = app(ProvisioningService::class);
        $service = $this->makeService();
        $service->update([
            'status' => Service::STATUS_ACTIVE, 'ptero_server_id' => 42,
            'properties' => array_merge($service->properties ?? [], ['allocation_id' => 7]),
        ]);

        $bigger = Product::query()->create([
            'slug' => 'mc-big', 'name' => ['ar' => 'كبير', 'en' => 'Big'],
            'server_type' => 'pterodactyl', 'active' => true,
            'settings' => ['nest_id' => 1, 'egg_id' => 3, 'node_id' => 2, 'memory' => 4096, 'cpu' => 200, 'disk' => 10240],
        ]);

        $provisioning->upgradeServer($service, $bigger);

        $this->assertEquals($bigger->id, $service->fresh()->product_id);
        // The auto allocation_id from the original product settings
        // (null) must not clobber the stored primary allocation.
        $this->assertEquals(7, $service->fresh()->properties['allocation_id'] ?? null);

        // Real panels reject build updates without the allocation id
        // (sent raw, as the panel reports it in server attributes).
        Http::assertSent(function ($request) {
            return $request->method() === 'PATCH'
                && ($request->data()['memory'] ?? null) === 4096
                && ($request->data()['allocation'] ?? null) === 7;
        });
    }

    public function test_create_server_dispatches_queued_job(): void
    {
        Queue::fake();

        $provisioning = app(ProvisioningService::class);
        $service = $this->makeService();

        $this->assertTrue($provisioning->createServer($service));
        Queue::assertPushed(CreateJob::class);
        $this->assertEquals(Service::STATUS_PENDING, $service->fresh()->status);

        (new CreateJob($service->fresh()))->handle();

        $this->assertEquals(Service::STATUS_ACTIVE, $service->fresh()->status);
    }

    public function test_provisioning_uses_bound_instance_panel(): void
    {
        $instance = ServerInstance::query()->create([
            'extension' => 'pterodactyl',
            'name' => 'Second panel',
            'enabled' => true,
            'settings' => ['url' => 'https://panel2.test', 'key' => 'ptla_second'],
        ]);

        $product = Product::query()->create([
            'slug' => 'mc-inst', 'name' => ['ar' => 'نسخة', 'en' => 'Inst'],
            'server_type' => 'pterodactyl', 'server_instance_id' => $instance->id, 'active' => true,
            'settings' => ['nest_id' => 1, 'egg_id' => 3, 'node_id' => 2, 'memory' => 1024, 'cpu' => 100, 'disk' => 5120],
        ]);
        $product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        $service = Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $product->id,
            'cycle' => 'monthly',
            'status' => Service::STATUS_PENDING,
            'server_type' => 'pterodactyl',
            'server_instance_id' => $instance->id,
            'properties' => array_merge($product->settings, ['server_name' => 'InstServer']),
            'expires_at' => now()->addMonth(),
        ]);

        $this->assertTrue(app(ProvisioningService::class)->createServer($service));
        $this->assertEquals(Service::STATUS_ACTIVE, $service->fresh()->status);

        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && str_contains($request->url(), 'panel2.test/api/application/servers');
        });
    }

    public function test_fetch_options_and_node_status(): void
    {
        $driver = app(ServerManager::class)->find('pterodactyl');

        $options = $driver->fetchOptions();
        $this->assertEquals('Minecraft', $options['nests'][0]['name']);
        $this->assertEquals('Node 1', $options['nodes'][0]['name']);

        $status = $driver->nodeStatus();
        $this->assertTrue($status[0]['online']);
    }

    public function test_get_product_config_returns_driver_fields(): void
    {
        $driver = app(ServerManager::class)->find('pterodactyl');

        $fields = collect($driver->getProductConfig(['nest_id' => 1]));
        $names = $fields->pluck('name')->all();

        foreach (['location_ids', 'node_id', 'nest_id', 'egg_id', 'memory', 'swap', 'disk', 'io', 'cpu', 'cpu_pinning', 'databases', 'backups', 'allocations', 'port_array', 'port_range', 'dedicated_ip', 'skip_scripts', 'start_on_completion', 'oom_killer'] as $expected) {
            $this->assertContains($expected, $names);
        }

        $nest = $fields->firstWhere('name', 'nest_id');
        $this->assertEquals('Minecraft', $nest['options'][1] ?? null);

        $egg = $fields->firstWhere('name', 'egg_id');
        $this->assertEquals('Paper', $egg['options'][3] ?? null);
    }

    public function test_create_server_with_port_array_assigns_ports(): void
    {
        $product = Product::query()->create([
            'slug' => 'mc-ports', 'name' => ['ar' => 'بورتات', 'en' => 'Ports'],
            'server_type' => 'pterodactyl', 'active' => true,
            'settings' => [
                'nest_id' => 1, 'egg_id' => 3, 'node_id' => 2,
                'memory' => 1024, 'swap' => 0, 'disk' => 5120, 'cpu' => 100, 'io' => 500,
                'port_array' => '{"SERVER_PORT": 25580, "QUERY_PORT": 25581}',
            ],
        ]);
        $product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        $service = Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $product->id,
            'cycle' => 'monthly',
            'status' => Service::STATUS_PENDING,
            'server_type' => 'pterodactyl',
            'properties' => array_merge($product->settings, ['server_name' => 'PortsServer']),
            'expires_at' => now()->addMonth(),
        ]);

        $this->assertTrue(app(ProvisioningService::class)->createServer($service));

        Http::assertSent(function ($request) {
            if ($request->method() !== 'POST' || ! str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/servers')) {
                return false;
            }

            $data = $request->data();

            return ($data['allocation']['default'] ?? null) === 7
                && ($data['allocation']['additional'] ?? null) === [8]
                && (string) ($data['environment']['SERVER_PORT'] ?? '') === '25580'
                && (string) ($data['environment']['QUERY_PORT'] ?? '') === '25581'
                && ($data['feature_limits']['allocations'] ?? null) === 2;
        });
    }

    public function test_create_server_auto_deploys_to_locations(): void
    {
        $product = Product::query()->create([
            'slug' => 'mc-deploy', 'name' => ['ar' => 'توزيع', 'en' => 'Deploy'],
            'server_type' => 'pterodactyl', 'active' => true,
            'settings' => [
                'nest_id' => 1, 'egg_id' => 3, 'location_ids' => [5],
                'memory' => 1024, 'swap' => 0, 'disk' => 5120, 'cpu' => 100, 'io' => 500,
                'dedicated_ip' => '1', 'port_range' => '25565-25580, 25590',
            ],
        ]);
        $product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        $service = Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $product->id,
            'cycle' => 'monthly',
            'status' => Service::STATUS_PENDING,
            'server_type' => 'pterodactyl',
            'properties' => array_merge($product->settings, ['server_name' => 'DeployServer']),
            'expires_at' => now()->addMonth(),
        ]);

        $this->assertTrue(app(ProvisioningService::class)->createServer($service));

        Http::assertSent(function ($request) {
            if ($request->method() !== 'POST' || ! str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/servers')) {
                return false;
            }

            $data = $request->data();

            return ($data['deploy']['locations'] ?? null) === [5]
                && ($data['deploy']['dedicated_ip'] ?? null) === true
                && ($data['deploy']['port_range'] ?? null) === ['25565-25580', '25590']
                && ! isset($data['allocation']);
        });
    }

    public function test_upgrade_patches_startup_preserving_environment(): void
    {
        $provisioning = app(ProvisioningService::class);
        $service = $this->makeService();
        $service->update([
            'status' => Service::STATUS_ACTIVE, 'ptero_server_id' => 42,
            'properties' => array_merge($service->properties ?? [], ['allocation_id' => 7]),
        ]);

        $bigger = Product::query()->create([
            'slug' => 'mc-big2', 'name' => ['ar' => 'كبير2', 'en' => 'Big2'],
            'server_type' => 'pterodactyl', 'active' => true,
            'settings' => ['nest_id' => 1, 'egg_id' => 3, 'node_id' => 2, 'memory' => 4096, 'cpu' => 200, 'disk' => 10240],
        ]);

        $this->assertTrue($provisioning->upgradeServer($service, $bigger));

        Http::assertSent(function ($request) {
            if ($request->method() !== 'PATCH' || ! str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/servers/42/startup')) {
                return false;
            }

            $data = $request->data();

            return ($data['environment']['FOO'] ?? null) === 'bar'
                && ($data['egg'] ?? null) === 3
                && ($data['image'] ?? null) === 'ghcr.io/img'
                && ($data['startup'] ?? null) === 'java -jar server.jar';
        });
    }
}
