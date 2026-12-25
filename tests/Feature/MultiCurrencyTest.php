<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Referral;
use App\Models\Service;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\BillingService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MultiCurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        Currency::query()->create(['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'rate' => 1, 'active' => true, 'is_default' => true]);
        Currency::query()->create(['code' => 'EGP', 'name' => 'Egyptian Pound', 'symbol' => 'E£', 'rate' => 48, 'active' => true]);

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
            'balance' => 0, 'country' => 'US', 'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');

        $this->product = Product::query()->create([
            'slug' => 'multi-plan', 'name' => ['en' => 'Multi Plan'],
            'server_type' => 'none', 'setup_fee' => 0, 'active' => true,
        ]);
        $this->product->prices()->create(['cycle' => 'monthly', 'price' => 100]);
    }

    protected function wallet(): WalletService
    {
        return app(WalletService::class);
    }

    protected function billing(): BillingService
    {
        return app(BillingService::class);
    }

    public function test_wallet_balances_are_isolated_per_currency(): void
    {
        $this->wallet()->credit($this->client, 100, WalletTransaction::REASON_TOPUP, null, 'USD');
        $this->wallet()->credit($this->client, 4800, WalletTransaction::REASON_TOPUP, null, 'EGP');

        $this->assertEquals(100.0, $this->wallet()->balance($this->client->fresh(), 'USD'));
        $this->assertEquals(4800.0, $this->wallet()->balance($this->client->fresh(), 'EGP'));

        // The legacy column mirrors the base currency only.
        $this->assertEquals(100.0, (float) $this->client->fresh()->balance);

        $this->wallet()->debit($this->client, 800, WalletTransaction::REASON_PURCHASE, null, 'EGP');

        $this->assertEquals(100.0, $this->wallet()->balance($this->client->fresh(), 'USD'));
        $this->assertEquals(4000.0, $this->wallet()->balance($this->client->fresh(), 'EGP'));
        $this->assertEquals(100.0, (float) $this->client->fresh()->balance);

        $tx = $this->client->walletTransactions()->latest('id')->firstOrFail();
        $this->assertEquals('EGP', $tx->currency);
        $this->assertEquals(-800.0, (float) $tx->amount);
        $this->assertEquals(4000.0, (float) $tx->balance_after);
    }

    public function test_legacy_balance_seeds_the_base_wallet_row(): void
    {
        $user = User::query()->create([
            'name' => 'Legacy', 'email' => 'legacy@test.com', 'password' => 'password',
            'balance' => 250, 'email_verified_at' => now(),
        ]);
        $user->assignRole('client');

        $this->assertEquals(250.0, $this->wallet()->balance($user->fresh(), 'USD'));
        $this->assertEquals(0.0, $this->wallet()->balance($user->fresh(), 'EGP'));

        $this->wallet()->debit($user, 50, WalletTransaction::REASON_PURCHASE);

        $this->assertEquals(200.0, (float) $user->fresh()->balance);
        $this->assertEquals(200.0, $this->wallet()->balance($user->fresh(), 'USD'));
    }

    public function test_topup_credits_only_its_currency(): void
    {
        $invoice = $this->billing()->createWalletTopupInvoice($this->client, 4800, 'EGP');
        $this->assertEquals('EGP', $invoice->currency);

        $this->billing()->markInvoicePaid($invoice, 'manual', 'txn-egp-1', []);

        $this->assertEquals(4800.0, $this->wallet()->balance($this->client->fresh(), 'EGP'));
        $this->assertEquals(0.0, $this->wallet()->balance($this->client->fresh(), 'USD'));
        $this->assertEquals(0.0, (float) $this->client->fresh()->balance);
    }

    public function test_wallet_payment_uses_invoice_currency_balance(): void
    {
        $this->wallet()->credit($this->client, 10000, WalletTransaction::REASON_TOPUP, null, 'USD');

        $order = $this->billing()->createOrder($this->client, [
            ['product_id' => $this->product->id, 'cycle' => 'monthly'],
        ], null, 'EGP');
        $invoice = $order->invoices()->latest()->firstOrFail();

        // Rich in USD, empty in EGP: an EGP invoice cannot be wallet-paid.
        $this->assertFalse($this->billing()->payWithWallet($this->client->fresh(), $invoice));

        $this->wallet()->credit($this->client, 4800, WalletTransaction::REASON_TOPUP, null, 'EGP');
        $this->assertTrue($this->billing()->payWithWallet($this->client->fresh(), $invoice));

        $this->assertEquals(0.0, $this->wallet()->balance($this->client->fresh(), 'EGP'));
        $this->assertEquals(10000.0, $this->wallet()->balance($this->client->fresh(), 'USD'));
    }

    public function test_partial_wallet_applies_invoice_currency_only(): void
    {
        $this->wallet()->credit($this->client, 500, WalletTransaction::REASON_TOPUP, null, 'USD');
        $this->wallet()->credit($this->client, 800, WalletTransaction::REASON_TOPUP, null, 'EGP');

        $order = $this->billing()->createOrder($this->client, [
            ['product_id' => $this->product->id, 'cycle' => 'monthly'],
        ], null, 'EGP');
        $invoice = $order->invoices()->latest()->firstOrFail();

        $after = $this->billing()->applyPartialWallet($this->client->fresh(), $invoice);

        $this->assertEquals(4000.0, (float) $after->total);
        $this->assertEquals(800.0, (float) $after->meta['wallet_paid']);
        $this->assertEquals(500.0, $this->wallet()->balance($this->client->fresh(), 'USD'));
        $this->assertEquals(0.0, $this->wallet()->balance($this->client->fresh(), 'EGP'));
    }

    public function test_fulfilled_service_remembers_invoice_currency(): void
    {
        $this->wallet()->credit($this->client, 4800, WalletTransaction::REASON_TOPUP, null, 'EGP');

        $order = $this->billing()->createOrder($this->client, [
            ['product_id' => $this->product->id, 'cycle' => 'monthly'],
        ], null, 'EGP');
        $this->assertTrue($this->billing()->payWithWallet(
            $this->client->fresh(), $order->invoices()->latest()->firstOrFail()
        ));

        $service = $this->client->services()->firstOrFail();
        $this->assertEquals('EGP', $service->currency);
    }

    public function test_renewal_and_upgrade_bill_in_service_currency(): void
    {
        $service = Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $this->product->id,
            'cycle' => 'monthly',
            'currency' => 'EGP',
            'status' => Service::STATUS_ACTIVE,
            'server_type' => 'none',
            'expires_at' => now()->addMonth(),
        ]);

        $renewal = $this->billing()->createRenewalInvoice($service->fresh());
        $this->assertEquals('EGP', $renewal->currency);
        $this->assertEquals(4800.0, (float) $renewal->total);

        $pro = Product::query()->create([
            'slug' => 'multi-pro', 'name' => ['en' => 'Multi Pro'],
            'server_type' => 'none', 'setup_fee' => 0, 'active' => true,
        ]);
        $pro->prices()->create(['cycle' => 'monthly', 'price' => 250]);

        $upgrade = $this->billing()->createUpgradeInvoice($service->fresh(), $pro);
        $this->assertEquals('EGP', $upgrade->currency);
        // Full-cycle difference (150 base) at the frozen rate.
        $this->assertEquals(7200.0, (float) $upgrade->total);
    }

    public function test_renewal_uses_current_rate_for_service_currency(): void
    {
        $service = Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $this->product->id,
            'cycle' => 'monthly',
            'currency' => 'EGP',
            'status' => Service::STATUS_ACTIVE,
            'server_type' => 'none',
            'expires_at' => now()->addMonth(),
        ]);

        Currency::query()->where('code', 'EGP')->update(['rate' => 50]);
        Currency::clearCache();

        $renewal = $this->billing()->createRenewalInvoice($service->fresh());
        $this->assertEquals(5000.0, (float) $renewal->total);
        $this->assertEquals(100.0, (float) $renewal->meta['fx']['base']['total']);
    }

    public function test_topup_refund_claws_back_invoice_currency_only(): void
    {
        $invoice = $this->billing()->createWalletTopupInvoice($this->client, 4800, 'EGP');
        $this->billing()->markInvoicePaid($invoice, 'manual', 'txn-egp-2', []);

        $this->wallet()->credit($this->client, 100, WalletTransaction::REASON_TOPUP, null, 'USD');
        $this->wallet()->debit($this->client, 800, WalletTransaction::REASON_PURCHASE, null, 'EGP');

        $this->billing()->applyRefund($invoice->fresh());

        $this->assertEquals(0.0, $this->wallet()->balance($this->client->fresh(), 'EGP'));
        $this->assertEquals(100.0, $this->wallet()->balance($this->client->fresh(), 'USD'));
        $this->assertEquals(Invoice::STATUS_REFUNDED, $invoice->fresh()->status);
    }

    public function test_referral_reward_lands_in_invoice_currency(): void
    {
        $referrer = User::query()->create([
            'name' => 'Ref', 'email' => 'ref@test.com', 'password' => 'password',
            'email_verified_at' => now(), 'referral_code' => 'REFEGP12',
        ]);
        $referrer->assignRole('client');
        $this->client->update(['referred_by' => $referrer->id]);
        Referral::query()->create(['referrer_id' => $referrer->id, 'referred_id' => $this->client->id]);

        $this->wallet()->credit($this->client, 4800, WalletTransaction::REASON_TOPUP, null, 'EGP');
        $order = $this->billing()->createOrder($this->client, [
            ['product_id' => $this->product->id, 'cycle' => 'monthly'],
        ], null, 'EGP');
        $this->billing()->payWithWallet($this->client->fresh(), $order->invoices()->latest()->firstOrFail());

        $referral = Referral::query()->firstOrFail();
        $this->assertEquals('credited', $referral->status);
        $this->assertEquals('EGP', $referral->currency);
        $this->assertEquals(480.0, (float) $referral->reward);
        $this->assertEquals(480.0, $this->wallet()->balance($referrer->fresh(), 'EGP'));
        $this->assertEquals(0.0, $this->wallet()->balance($referrer->fresh(), 'USD'));
    }
}
