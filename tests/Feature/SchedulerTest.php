<?php

namespace Tests\Feature;

use App\Jobs\DeliverWebhook;
use App\Mail\DevliopayMail;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SchedulerTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');

        $this->product = Product::query()->create([
            'slug' => 'basic', 'name' => ['ar' => 'ب', 'en' => 'Basic'],
            'server_type' => 'none', 'active' => true,
        ]);
        $this->product->prices()->create(['cycle' => 'monthly', 'price' => 100]);
    }

    protected function makeService(string $status, ?string $expires): Service
    {
        return Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $this->product->id,
            'cycle' => 'monthly',
            'status' => $status,
            'server_type' => 'none',
            'expires_at' => $expires,
            'suspended_at' => $status === Service::STATUS_SUSPENDED ? now()->subDays(10) : null,
        ]);
    }

    public function test_suspend_expired_without_paid_renewal(): void
    {
        $service = $this->makeService(Service::STATUS_ACTIVE, now()->subDay()->toDateTimeString());

        $this->artisan('billing:suspend-expired')->assertSuccessful();

        $this->assertEquals(Service::STATUS_SUSPENDED, $service->fresh()->status);
    }

    public function test_expired_with_paid_renewal_stays_active(): void
    {
        $service = $this->makeService(Service::STATUS_ACTIVE, now()->subDays(5)->toDateTimeString());

        $billing = app(BillingService::class);
        $invoice = $billing->createRenewalInvoice($service);
        $billing->markInvoicePaid($invoice, 'manual', 'tx', []);

        // Simulate: payment recorded but expiry still in the past
        $service->update(['expires_at' => now()->subDay(), 'status' => Service::STATUS_ACTIVE]);

        $this->artisan('billing:suspend-expired')->assertSuccessful();

        $this->assertEquals(Service::STATUS_ACTIVE, $service->fresh()->status);
    }

    public function test_renew_marks_overdue_and_creates_renewals(): void
    {
        $billing = app(BillingService::class);
        $order = $billing->createOrder($this->client, [
            ['product_id' => $this->product->id, 'cycle' => 'monthly'],
        ]);
        $invoice = $order->invoices()->latest()->firstOrFail();
        $invoice->update(['due_date' => now()->subDay(), 'status' => Invoice::STATUS_PENDING]);

        $service = $this->makeService(Service::STATUS_ACTIVE, now()->addDay()->toDateTimeString());
        $farService = $this->makeService(Service::STATUS_ACTIVE, now()->addDays(30)->toDateTimeString());

        $this->artisan('billing:renew')->assertSuccessful();

        $this->assertEquals(Invoice::STATUS_OVERDUE, $invoice->fresh()->status);

        $renewal = Invoice::query()
            ->where('service_id', $service->id)
            ->where('type', Invoice::TYPE_RENEWAL)
            ->first();
        $this->assertNotNull($renewal);

        $this->assertFalse(Invoice::query()
            ->where('service_id', $farService->id)
            ->where('type', Invoice::TYPE_RENEWAL)
            ->exists());
    }

    public function test_terminate_past_grace_only(): void
    {
        $old = $this->makeService(Service::STATUS_SUSPENDED, now()->subDays(20)->toDateTimeString());
        $recent = $this->makeService(Service::STATUS_SUSPENDED, now()->subDays(20)->toDateTimeString());
        $recent->update(['suspended_at' => now()->subDay()]);

        $this->artisan('billing:terminate-expired')->assertSuccessful();

        $this->assertEquals(Service::STATUS_TERMINATED, $old->fresh()->status);
        $this->assertEquals(Service::STATUS_SUSPENDED, $recent->fresh()->status);
    }

    public function test_auto_renew_skips_users_without_saved_card(): void
    {
        $service = $this->makeService(Service::STATUS_ACTIVE, now()->addDay()->toDateTimeString());

        $invoice = app(BillingService::class)->createRenewalInvoice($service);
        $invoice->update(['due_date' => now()->subDay(), 'status' => Invoice::STATUS_OVERDUE]);

        // No Stripe keys and no saved card in test env → no-op, stays payable.
        $result = app(BillingService::class)->attemptAutoRenewals();

        $this->assertEquals(['charged' => 0, 'failed' => 0], $result);
        $this->assertTrue($invoice->fresh()->isPayable());
    }

    public function test_outgoing_webhooks_go_through_queue(): void
    {
        $job = new DeliverWebhook(1, 'invoice.paid', ['invoice_id' => 1]);

        $this->assertInstanceOf(ShouldQueue::class, $job);
        $this->assertInstanceOf(ShouldQueue::class, new DevliopayMail(
            subjectLine: 't', title: 't', tag: 'TEST',
        ));
    }
}
