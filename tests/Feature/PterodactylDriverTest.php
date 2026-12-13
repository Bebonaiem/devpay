<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Services\ProvisioningService;
use App\Services\ServerManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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
                $this->assertEquals(1024, $request->data()['limits']['memory']);
                $this->assertEquals(9, $request->data()['allocation']['default']);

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

        // Real panels reject build updates without allocation.default.
        Http::assertSent(function ($request) {
            return $request->method() === 'PATCH'
                && $request->data()['memory'] === 4096
                && ($request->data()['allocation']['default'] ?? null) === 7;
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
}
