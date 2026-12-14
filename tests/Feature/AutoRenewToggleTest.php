<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AutoRenewToggleTest extends TestCase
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
        $this->owner->forceFill(['stripe_customer_id' => 'cus_test', 'stripe_pm_id' => 'pm_test'])->save();

        $this->stranger = User::query()->create([
            'name' => 'Stranger', 'email' => 'stranger@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->stranger->assignRole('client');

        $this->product = Product::query()->create([
            'slug' => 'autorenew-plan', 'name' => ['en' => 'AutoRenew Plan'],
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
            'server_type' => 'none', 'expires_at' => now()->addDays(30),
        ], $attrs));
    }

    protected function dueRenewal(Service $service): Invoice
    {
        $invoice = app(BillingService::class)->createRenewalInvoice($service->fresh());
        $invoice->update(['due_date' => now()->subDay(), 'status' => Invoice::STATUS_OVERDUE]);

        return $invoice->fresh();
    }

    protected function enableStripeGateway(): void
    {
        Setting::set('gateway.stripe.enabled', '1');
        Setting::set('gateway.stripe.restricted_key', 'rk_test_fake');
        Setting::flushCache();
    }

    public function test_owner_toggles_auto_renew(): void
    {
        $service = $this->makeService();
        $this->assertTrue($service->fresh()->auto_renew);

        $this->actingAs($this->owner)
            ->post(route('services.auto-renew.toggle', $service))
            ->assertRedirect()
            ->assertSessionHas('status', 'Auto-renew settings saved.');

        $this->assertFalse($service->fresh()->auto_renew);
        $this->assertDatabaseHas('activity_logs', ['action' => 'service.auto_renew_toggled', 'subject_id' => $service->id]);

        $this->actingAs($this->owner)
            ->post(route('services.auto-renew.toggle', $service))
            ->assertRedirect();

        $this->assertTrue($service->fresh()->auto_renew);
    }

    public function test_opted_out_service_is_skipped_by_attempt_auto_renewals(): void
    {
        $this->enableStripeGateway();
        $service = $this->makeService(['auto_renew' => false]);
        $invoice = $this->dueRenewal($service);

        $result = app(BillingService::class)->attemptAutoRenewals();

        $this->assertEquals(['charged' => 0, 'failed' => 0], $result);
        $this->assertTrue($invoice->fresh()->isPayable());
    }

    public function test_opted_in_service_reaches_the_gateway_charge_attempt(): void
    {
        $this->enableStripeGateway();
        $service = $this->makeService();
        $invoice = $this->dueRenewal($service);

        // The fake key is rejected, but the attempt itself must happen:
        // charged stays 0 while failed goes to 1 (vs. 0/0 when opted out).
        $result = app(BillingService::class)->attemptAutoRenewals();

        $this->assertEquals(0, $result['charged']);
        $this->assertEquals(1, $result['failed']);
        $this->assertTrue($invoice->fresh()->isPayable());
    }

    public function test_non_owner_cannot_toggle_auto_renew(): void
    {
        $service = $this->makeService();

        $this->actingAs($this->stranger)
            ->post(route('services.auto-renew.toggle', $service))
            ->assertForbidden();

        $this->assertTrue($service->fresh()->auto_renew);
    }

    public function test_terminated_service_cannot_be_toggled(): void
    {
        $service = $this->makeService(['status' => Service::STATUS_TERMINATED]);

        $this->actingAs($this->owner)
            ->post(route('services.auto-renew.toggle', $service))
            ->assertSessionHasErrors('auto_renew');

        $this->assertTrue($service->fresh()->auto_renew);
    }
}
