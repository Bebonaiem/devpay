<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceRenameTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected User $stranger;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        $this->owner = User::query()->create([
            'name' => 'Owner', 'email' => 'owner@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->owner->assignRole('client');

        $this->stranger = User::query()->create([
            'name' => 'Stranger', 'email' => 'stranger@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->stranger->assignRole('client');

        $this->product = Product::query()->create([
            'slug' => 'rename-plan', 'name' => ['en' => 'Rename Plan'],
            'server_type' => 'none', 'active' => true,
        ]);
        $this->product->prices()->create(['cycle' => 'monthly', 'price' => 100]);
    }

    protected function makeService(array $attrs = []): Service
    {
        return Service::query()->create(array_merge([
            'user_id' => $this->owner->id,
            'product_id' => $this->product->id,
            'cycle' => 'monthly', 'status' => Service::STATUS_ACTIVE,
            'server_type' => 'none', 'expires_at' => now()->addMonth(),
            'properties' => ['server_name' => 'Old Name'],
        ], $attrs));
    }

    public function test_owner_can_rename_unprovisioned_service(): void
    {
        $service = $this->makeService();

        $this->actingAs($this->owner)
            ->post(route('services.rename', $service), ['name' => 'My Cool Server'])
            ->assertRedirect()
            ->assertSessionHas('status', 'Server renamed.');

        $this->assertEquals('My Cool Server', $service->fresh()->properties['server_name']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'service.renamed', 'subject_id' => $service->id]);
    }

    public function test_rename_validation_and_ownership(): void
    {
        $service = $this->makeService();

        $this->actingAs($this->owner)
            ->post(route('services.rename', $service), ['name' => ''])
            ->assertSessionHasErrors('name');

        $this->actingAs($this->stranger)
            ->post(route('services.rename', $service), ['name' => 'Hijacked'])
            ->assertForbidden();

        $this->assertEquals('Old Name', $service->fresh()->properties['server_name']);
    }

    public function test_panel_rename_sends_name_and_current_owner(): void
    {
        Setting::set('server.pterodactyl.enabled', '1');
        Setting::set('server.pterodactyl.url', 'https://panel.test');
        Setting::set('server.pterodactyl.key', 'ptla_fake');

        $panelProduct = Product::query()->create([
            'slug' => 'rename-panel-plan', 'name' => ['en' => 'Panel Plan'],
            'server_type' => 'pterodactyl', 'active' => true,
        ]);
        $panelProduct->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        $service = $this->makeService([
            'product_id' => $panelProduct->id,
            'server_type' => 'pterodactyl',
            'ptero_server_id' => 55,
            'ptero_user_id' => 66,
        ]);

        Http::fake([
            'https://panel.test/*' => Http::response([
                'data' => ['attributes' => ['id' => 55, 'name' => 'Old Name', 'user' => 66]],
            ], 200),
        ]);

        $this->actingAs($this->owner)
            ->post(route('services.rename', $service), ['name' => 'Brand New'])
            ->assertRedirect()
            ->assertSessionHas('status', 'Server renamed.');

        $this->assertEquals('Brand New', $service->fresh()->properties['server_name']);

        Http::assertSent(fn ($r) => str_contains($r->url(), '/servers/55/details')
            && ($r->data()['name'] ?? null) === 'Brand New'
            && ($r->data()['user'] ?? null) === 66);
    }

    public function test_panel_failure_keeps_old_name(): void
    {
        Setting::set('server.pterodactyl.enabled', '1');
        Setting::set('server.pterodactyl.url', 'https://panel.test');
        Setting::set('server.pterodactyl.key', 'ptla_fake');

        $panelProduct = Product::query()->create([
            'slug' => 'rename-panel-plan-2', 'name' => ['en' => 'Panel Plan 2'],
            'server_type' => 'pterodactyl', 'active' => true,
        ]);
        $panelProduct->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        $service = $this->makeService([
            'product_id' => $panelProduct->id,
            'server_type' => 'pterodactyl',
            'ptero_server_id' => 55,
            'ptero_user_id' => 66,
        ]);

        Http::fake(fn ($request) => str_contains($request->url(), '/details')
            ? Http::response(['errors' => [['detail' => 'boom']]], 500)
            : Http::response(['data' => ['attributes' => ['id' => 55, 'name' => 'Old Name', 'user' => 66]]], 200));

        $this->actingAs($this->owner)
            ->post(route('services.rename', $service), ['name' => 'Brand New'])
            ->assertSessionHasErrors('rename');

        $this->assertEquals('Old Name', $service->fresh()->properties['server_name']);
    }
}
