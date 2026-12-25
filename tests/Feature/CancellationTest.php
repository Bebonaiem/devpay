<?php

namespace Tests\Feature;

use App\Models\CancellationRequest;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CancellationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $client;

    protected Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'client'] as $role) {
            Role::findOrCreate($role);
        }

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

        $product = Product::query()->create([
            'slug' => 'basic', 'name' => ['en' => 'Basic'],
            'server_type' => 'none', 'active' => true,
        ]);
        $product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        $this->service = Service::query()->create([
            'user_id' => $this->client->id, 'product_id' => $product->id,
            'cycle' => 'monthly', 'status' => Service::STATUS_ACTIVE,
            'server_type' => 'none', 'expires_at' => now()->addMonth(),
        ]);
    }

    public function test_client_requests_and_admin_approves(): void
    {
        $this->actingAs($this->client)->get(route('services.cancel', $this->service))->assertOk();

        $this->actingAs($this->client)->post(route('services.cancel.store', $this->service), [
            'reason' => 'too_expensive', 'note' => 'Found cheaper.',
        ])->assertRedirect(route('services.show', $this->service));

        $req = CancellationRequest::first();
        $this->assertEquals('pending', $req->status);

        // Duplicate request blocked.
        $this->actingAs($this->client)->post(route('services.cancel.store', $this->service), [
            'reason' => 'other',
        ])->assertStatus(422);

        // Admin approves → terminated.
        $this->actingAs($this->admin)
            ->post(route('admin.cancellations.approve', $req))
            ->assertRedirect();

        $this->assertEquals('approved', $req->fresh()->status);
        $this->assertEquals(Service::STATUS_TERMINATED, $this->service->fresh()->status);
    }

    public function test_admin_rejects_and_service_survives(): void
    {
        $req = CancellationRequest::query()->create([
            'service_id' => $this->service->id, 'user_id' => $this->client->id,
            'reason' => 'other', 'status' => 'pending',
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.cancellations.reject', $req))
            ->assertRedirect();

        $this->assertEquals('rejected', $req->fresh()->status);
        $this->assertEquals(Service::STATUS_ACTIVE, $this->service->fresh()->status);
    }

    public function test_cannot_cancel_terminated_service(): void
    {
        $this->service->update(['status' => Service::STATUS_TERMINATED]);

        $this->actingAs($this->client)->get(route('services.cancel', $this->service))->assertStatus(422);
    }

    public function test_admin_cancellations_index(): void
    {
        $this->actingAs($this->admin)->get(route('admin.cancellations.index'))->assertOk();
    }
}
