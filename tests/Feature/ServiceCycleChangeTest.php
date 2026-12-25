<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceCycleChangeTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected User $stranger;

    protected Product $product;

    protected Service $service;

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
            'slug' => 'cycle-plan', 'name' => ['en' => 'Cycle Plan'],
            'server_type' => 'none', 'active' => true,
        ]);
        $this->product->prices()->create(['cycle' => 'monthly', 'price' => 100]);
        $this->product->prices()->create(['cycle' => 'annually', 'price' => 1000]);

        $this->service = Service::query()->create([
            'user_id' => $this->owner->id,
            'product_id' => $this->product->id,
            'cycle' => 'monthly', 'status' => Service::STATUS_ACTIVE,
            'server_type' => 'none', 'expires_at' => now()->addDays(30),
        ]);
    }

    public function test_cycle_change_applies_from_next_renewal(): void
    {
        $this->actingAs($this->owner)
            ->post(route('services.cycle', $this->service), ['cycle' => 'annually'])
            ->assertRedirect()
            ->assertSessionHas('status', 'Billing cycle changed. It applies from the next renewal.');

        $this->assertEquals('annually', $this->service->fresh()->cycle);
        $this->assertDatabaseHas('activity_logs', ['action' => 'service.cycle_changed', 'subject_id' => $this->service->id]);

        $oldExpiry = $this->service->fresh()->expires_at->copy();
        $billing = app(BillingService::class);
        $renewal = $billing->createRenewalInvoice($this->service->fresh());
        $this->assertEquals(1000.0, (float) $renewal->total);

        $billing->markInvoicePaid($renewal, 'manual', 'tx-cycle', []);

        $this->assertGreaterThanOrEqual(364, $oldExpiry->diffInDays($this->service->fresh()->expires_at));
    }

    public function test_pending_renewal_invoice_blocks_cycle_change(): void
    {
        app(BillingService::class)->createRenewalInvoice($this->service->fresh());

        $this->actingAs($this->owner)
            ->post(route('services.cycle', $this->service), ['cycle' => 'annually'])
            ->assertSessionHasErrors('cycle');

        $this->assertEquals('monthly', $this->service->fresh()->cycle);
    }

    public function test_unoffered_same_and_terminated_cycles_are_rejected(): void
    {
        $this->actingAs($this->owner)
            ->post(route('services.cycle', $this->service), ['cycle' => 'quarterly'])
            ->assertSessionHasErrors('cycle');

        $this->actingAs($this->owner)
            ->post(route('services.cycle', $this->service), ['cycle' => 'monthly'])
            ->assertSessionHasErrors('cycle');

        $terminated = Service::query()->create([
            'user_id' => $this->owner->id,
            'product_id' => $this->product->id,
            'cycle' => 'monthly', 'status' => Service::STATUS_TERMINATED,
            'server_type' => 'none', 'expires_at' => now()->subDay(),
        ]);

        $this->actingAs($this->owner)
            ->post(route('services.cycle', $terminated), ['cycle' => 'annually'])
            ->assertSessionHasErrors('cycle');
    }

    public function test_non_owner_cannot_change_cycle(): void
    {
        $this->actingAs($this->stranger)
            ->post(route('services.cycle', $this->service), ['cycle' => 'annually'])
            ->assertForbidden();

        $this->assertEquals('monthly', $this->service->fresh()->cycle);
    }
}
