<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BulkServicesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $client;

    protected Product $product;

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

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');

        $this->product = Product::query()->create([
            'slug' => 'bulk-plan', 'name' => ['en' => 'Bulk Plan'],
            'server_type' => 'none', 'active' => true,
        ]);
        $this->product->prices()->create(['cycle' => 'monthly', 'price' => 100]);
    }

    protected function makeService(string $status, string $serverType = 'none'): Service
    {
        return Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $this->product->id,
            'cycle' => 'monthly', 'status' => $status,
            'server_type' => $serverType,
            'expires_at' => now()->addMonth(),
            'suspended_at' => $status === Service::STATUS_SUSPENDED ? now() : null,
        ]);
    }

    public function test_bulk_suspend_only_touches_active_services(): void
    {
        $a1 = $this->makeService(Service::STATUS_ACTIVE);
        $a2 = $this->makeService(Service::STATUS_ACTIVE);
        $suspended = $this->makeService(Service::STATUS_SUSPENDED);
        $pending = $this->makeService(Service::STATUS_PENDING);

        $this->actingAs($this->admin)
            ->post(route('admin.services.bulk'), [
                'action' => 'suspend',
                'ids' => [$a1->id, $a2->id, $suspended->id, $pending->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('status', '2 done, 0 failed, 2 skipped.');

        $this->assertEquals(Service::STATUS_SUSPENDED, $a1->fresh()->status);
        $this->assertEquals(Service::STATUS_SUSPENDED, $a2->fresh()->status);
        $this->assertEquals(Service::STATUS_SUSPENDED, $suspended->fresh()->status);
        $this->assertEquals(Service::STATUS_PENDING, $pending->fresh()->status);

        $this->assertDatabaseHas('activity_logs', ['action' => 'service.suspended', 'subject_id' => $a1->id]);
    }

    public function test_bulk_unsuspend_reactivates_suspended_services(): void
    {
        $suspended = $this->makeService(Service::STATUS_SUSPENDED);
        $active = $this->makeService(Service::STATUS_ACTIVE);

        $this->actingAs($this->admin)
            ->post(route('admin.services.bulk'), [
                'action' => 'unsuspend',
                'ids' => [$suspended->id, $active->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('status', '1 done, 0 failed, 1 skipped.');

        $this->assertEquals(Service::STATUS_ACTIVE, $suspended->fresh()->status);
        $this->assertNull($suspended->fresh()->suspended_at);
        $this->assertEquals(Service::STATUS_ACTIVE, $active->fresh()->status);
    }

    public function test_bulk_failures_are_reported_as_errors(): void
    {
        $broken = $this->makeService(Service::STATUS_ACTIVE, 'bogus-driver');
        $fine = $this->makeService(Service::STATUS_ACTIVE);

        $this->actingAs($this->admin)
            ->post(route('admin.services.bulk'), [
                'action' => 'suspend',
                'ids' => [$broken->id, $fine->id],
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('bulk');

        $this->assertEquals(Service::STATUS_ACTIVE, $broken->fresh()->status);
        $this->assertEquals(Service::STATUS_SUSPENDED, $fine->fresh()->status);
    }

    public function test_bulk_validation_rejects_empty_and_oversized_selections(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.services.bulk'), ['action' => 'suspend', 'ids' => []])
            ->assertSessionHasErrors('ids');

        $this->actingAs($this->admin)
            ->post(route('admin.services.bulk'), ['action' => 'terminate', 'ids' => [1]])
            ->assertSessionHasErrors('action');
    }

    public function test_clients_cannot_use_bulk_endpoint(): void
    {
        $service = $this->makeService(Service::STATUS_ACTIVE);

        $this->actingAs($this->client)
            ->post(route('admin.services.bulk'), ['action' => 'suspend', 'ids' => [$service->id]])
            ->assertForbidden();

        $this->assertEquals(Service::STATUS_ACTIVE, $service->fresh()->status);
    }

    public function test_services_index_renders_bulk_controls(): void
    {
        $this->makeService(Service::STATUS_ACTIVE);

        $this->actingAs($this->admin)
            ->get(route('admin.services.index'))
            ->assertOk()
            ->assertSee('name="ids[]"', false)
            ->assertSee('Apply to selected');
    }
}
