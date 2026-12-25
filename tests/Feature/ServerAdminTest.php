<?php

namespace Tests\Feature;

use App\Models\GatewayInstance;
use App\Models\ServerInstance;
use App\Models\Setting;
use App\Models\User;
use App\Services\GatewayManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServerAdminTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin');
        Role::findOrCreate('client');

        $this->admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole('admin');

        Setting::set('server.pterodactyl.url', 'https://panel.test');
        Setting::set('server.pterodactyl.key', 'ptla_fake');
        Setting::set('server.pterodactyl.enabled', '1');
    }

    protected function fakePanelOk(): void
    {
        Http::fake(function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if (str_contains($path, '/nests')) {
                return Http::response(['data' => [
                    ['attributes' => ['id' => 1, 'name' => 'Minecraft']],
                ]], 200);
            }

            if (str_contains($path, '/eggs')) {
                return Http::response(['data' => [
                    ['attributes' => ['id' => 3, 'name' => 'Paper']],
                ]], 200);
            }

            if (str_contains($path, '/nodes')) {
                return Http::response(['data' => [
                    ['attributes' => ['id' => 2, 'name' => 'Node 1', 'maintenance_mode' => false]],
                ]], 200);
            }

            return Http::response(['data' => []], 200);
        });
    }

    public function test_test_connection_button_route_reports_success(): void
    {
        $this->fakePanelOk();

        $this->actingAs($this->admin)
            ->from(route('admin.servers.index'))
            ->post(route('admin.servers.test', 'pterodactyl'))
            ->assertRedirect(route('admin.servers.index'))
            ->assertSessionHas('status', fn ($value) => is_string($value) && str_contains($value, 'Connected'));
    }

    public function test_test_connection_route_reports_panel_error(): void
    {
        Http::fake(fn () => Http::response(['errors' => [['code' => 'UnauthorizedHttpException', 'detail' => 'Bad key']]], 401));

        $this->actingAs($this->admin)
            ->from(route('admin.servers.index'))
            ->post(route('admin.servers.test', 'pterodactyl'))
            ->assertRedirect(route('admin.servers.index'))
            ->assertSessionHas('gateway_error', fn ($value) => is_string($value) && str_contains($value, 'Panel error'));
    }

    public function test_save_and_test_persists_and_returns_to_edit_with_result(): void
    {
        $this->fakePanelOk();

        $this->actingAs($this->admin)
            ->put(route('admin.servers.update', 'pterodactyl'), [
                'enabled' => '1',
                'url' => 'https://panel.test',
                'key' => 'ptla_fake',
                'client_key' => '',
            ])
            ->assertRedirect(route('admin.servers.edit', 'pterodactyl'))
            ->assertSessionHas('status');

        $this->assertEquals('https://panel.test', Setting::get('server.pterodactyl.url'));
        $this->assertEquals('1', Setting::get('server.pterodactyl.enabled'));
    }

    public function test_servers_index_shows_test_connection_button(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.servers.index'))
            ->assertOk()
            ->assertSee(__('Test connection'));
    }

    public function test_admin_can_create_server_instance_with_encrypted_settings(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.servers.instances.store', 'pterodactyl'), [
                'name' => 'Second panel',
                'enabled' => '1',
                'url' => 'https://panel2.test',
                'key' => 'ptla_second_secret',
                'client_key' => '',
            ])
            ->assertRedirect(route('admin.servers.index'));

        $instance = ServerInstance::query()->first();
        $this->assertNotNull($instance);
        $this->assertEquals('Second panel', $instance->name);
        $this->assertEquals('https://panel2.test', $instance->settings['url'] ?? null);

        $raw = DB::table('server_instances')->where('id', $instance->id)->value('settings');
        $this->assertStringNotContainsString('ptla_second_secret', (string) $raw);
    }

    public function test_instance_test_route_uses_instance_credentials(): void
    {
        $instance = ServerInstance::query()->create([
            'extension' => 'pterodactyl',
            'name' => 'Second panel',
            'enabled' => true,
            'settings' => ['url' => 'https://panel2.test', 'key' => 'ptla_second_secret'],
        ]);

        $this->fakePanelOk();

        $this->actingAs($this->admin)
            ->from(route('admin.servers.index'))
            ->post(route('admin.servers.instances.test', ['pterodactyl', $instance->id]))
            ->assertRedirect(route('admin.servers.index'))
            ->assertSessionHas('status', fn ($value) => is_string($value) && str_contains($value, 'Connected'));

        Http::assertSent(fn ($request) => str_contains($request->url(), 'panel2.test'));
    }

    public function test_gateway_instance_resolution_by_selection(): void
    {
        $instance = GatewayInstance::query()->create([
            'extension' => 'stripe',
            'name' => 'Stripe second',
            'enabled' => true,
            'settings' => ['restricted_key' => 'rk_test_second'],
        ]);

        $manager = app(GatewayManager::class);

        $driver = $manager->resolveSelection('stripe:'.$instance->id, false);
        $this->assertNotNull($driver);
        $this->assertEquals($instance->id, $driver->instanceId());

        $entries = $manager->enabledEntries();
        $this->assertTrue($entries->contains(fn ($e) => ($e['key'] ?? null) === 'stripe:'.$instance->id));
    }
}
