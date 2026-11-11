<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Referral;
use App\Models\Service;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BillingExtraTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected Product $basic;

    protected Product $pro;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com',
            'password' => 'password', 'balance' => 10000, 'country' => 'US', 'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');

        $this->basic = Product::query()->create([
            'slug' => 'basic', 'name' => ['ar' => 'أساسية', 'en' => 'Basic'],
            'server_type' => 'none', 'active' => true,
        ]);
        $this->basic->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        $this->pro = Product::query()->create([
            'slug' => 'pro', 'name' => ['ar' => 'احترافية', 'en' => 'Pro'],
            'server_type' => 'none', 'active' => true,
            'settings' => ['memory' => 2048],
        ]);
        $this->pro->prices()->create(['cycle' => 'monthly', 'price' => 200]);
    }

    protected function makeService(?string $status = Service::STATUS_ACTIVE): Service
    {
        return Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $this->basic->id,
            'cycle' => 'monthly',
            'status' => $status,
            'server_type' => 'none',
            'expires_at' => now()->addDays(30),
        ]);
    }

    public function test_upgrade_invoice_is_prorated_and_fulfills(): void
    {
        $billing = app(BillingService::class);
        $service = $this->makeService();

        // Prorated on the actual remaining days: (200-100) * daysLeft/30
        $daysLeft = max(0, (int) now()->diffInDays($service->expires_at, false));
        $expected = round(100 * ($daysLeft / 30), 2);
        $invoice = $billing->createUpgradeInvoice($service, $this->pro);
        $this->assertEquals($expected, (float) $invoice->total);
        $this->assertEquals($this->pro->id, $invoice->meta['upgrade_to_product_id']);

        $billing->payWithWallet($this->client->fresh(), $invoice);

        $this->assertEquals('paid', $invoice->fresh()->status);
        $this->assertEquals($this->pro->id, $service->fresh()->product_id);
    }

    public function test_renewal_extends_expiry_and_unsuspends(): void
    {
        $billing = app(BillingService::class);

        $service = $this->makeService(Service::STATUS_SUSPENDED);
        $service->update(['expires_at' => now()->subDay(), 'suspended_at' => now()->subDay()]);

        $invoice = $billing->createRenewalInvoice($service);
        $this->assertEquals(Invoice::TYPE_RENEWAL, $invoice->type);

        $billing->payWithWallet($this->client->fresh(), $invoice);

        $fresh = $service->fresh();
        $this->assertEquals(Service::STATUS_ACTIVE, $fresh->status);
        $this->assertTrue($fresh->expires_at->isFuture());
    }

    public function test_referral_credited_once_on_first_order(): void
    {
        $referrer = User::query()->create([
            'name' => 'Ref', 'email' => 'ref@test.com', 'password' => 'password', 'email_verified_at' => now(),
            'referral_code' => 'REF12345',
        ]);
        $referrer->assignRole('client');

        $this->client->update(['referred_by' => $referrer->id]);
        Referral::query()->create(['referrer_id' => $referrer->id, 'referred_id' => $this->client->id]);

        $billing = app(BillingService::class);
        $order = $billing->createOrder($this->client, [
            ['product_id' => $this->basic->id, 'cycle' => 'monthly'],
        ]);
        $billing->payWithWallet($this->client->fresh(), $order->invoices()->latest()->firstOrFail());

        // 10% of 100
        $this->assertEquals(10.0, (float) $referrer->fresh()->balance);
        $this->assertEquals('credited', Referral::first()->status);

        // Second order must not credit again
        $order2 = $billing->createOrder($this->client, [
            ['product_id' => $this->basic->id, 'cycle' => 'monthly'],
        ]);
        $billing->payWithWallet($this->client->fresh(), $order2->invoices()->latest()->firstOrFail());

        $this->assertEquals(10.0, (float) $referrer->fresh()->balance);
    }

    public function test_mark_paid_is_idempotent(): void
    {
        $billing = app(BillingService::class);
        $order = $billing->createOrder($this->client, [
            ['product_id' => $this->basic->id, 'cycle' => 'monthly'],
        ]);
        $invoice = $order->invoices()->latest()->firstOrFail();

        $billing->markInvoicePaid($invoice, 'manual', 'tx-1', []);
        $billing->markInvoicePaid($invoice->fresh(), 'manual', 'tx-1', []);

        $this->assertEquals(1, $invoice->payments()->count());
        $this->assertEquals(1, $this->client->services()->count());
    }

    public function test_fixed_coupon_with_max_uses(): void
    {
        Coupon::query()->create([
            'code' => 'FLAT5', 'type' => 'fixed', 'value' => 5,
            'scope' => 'all', 'max_uses' => 1, 'active' => true,
        ]);

        $billing = app(BillingService::class);
        $quote = $billing->quote([['product_id' => $this->basic->id, 'cycle' => 'monthly']], 'FLAT5');
        $this->assertEquals(5.0, $quote['discount']);

        $order = $billing->createOrder($this->client, [
            ['product_id' => $this->basic->id, 'cycle' => 'monthly'],
        ], 'FLAT5');
        $billing->payWithWallet($this->client->fresh(), $order->invoices()->latest()->firstOrFail());

        $this->assertEquals(1, Coupon::where('code', 'FLAT5')->first()->used);

        $quote2 = $billing->quote([['product_id' => $this->basic->id, 'cycle' => 'monthly']], 'FLAT5');
        $this->assertEquals(0.0, $quote2['discount']);
        $this->assertNull($quote2['coupon']);
    }

    public function test_wallet_topup_credits_balance(): void
    {
        $user = User::query()->create([
            'name' => 'Poor', 'email' => 'poor@test.com', 'password' => 'password', 'balance' => 0, 'email_verified_at' => now(),
        ]);
        $user->assignRole('client');

        $billing = app(BillingService::class);
        $invoice = $billing->createWalletTopupInvoice($user, 50);

        $this->assertEquals(Invoice::TYPE_WALLET, $invoice->type);

        $billing->markInvoicePaid($invoice, 'manual', 'tx-topup', []);

        $this->assertEquals(50.0, (float) $user->fresh()->balance);
        $this->assertEquals(
            WalletTransaction::REASON_TOPUP,
            $user->walletTransactions()->first()->reason
        );
    }
}
