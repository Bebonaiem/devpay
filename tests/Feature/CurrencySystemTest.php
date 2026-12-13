<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Product;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\BillingService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CurrencySystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin');
        Role::findOrCreate('client');

        Currency::query()->create(['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'rate' => 1, 'active' => true, 'is_default' => true]);
        Currency::query()->create(['code' => 'EGP', 'name' => 'Egyptian Pound', 'symbol' => 'E£', 'rate' => 48, 'active' => true]);
    }

    protected function makeClient(): User
    {
        $user = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com',
            'password' => 'password', 'balance' => 0, 'country' => 'US', 'email_verified_at' => now(),
        ]);
        $user->assignRole('client');

        return $user;
    }

    protected function makeProduct(): Product
    {
        $product = Product::query()->create([
            'slug' => 'cur-plan', 'name' => ['en' => 'Cur Plan'],
            'server_type' => 'none', 'setup_fee' => 0, 'active' => true,
        ]);
        $product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        return $product;
    }

    protected function makeAdmin(): User
    {
        $admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com',
            'password' => 'password', 'email_verified_at' => now(),
        ]);
        $admin->assignRole('admin');

        return $admin;
    }

    public function test_orders_and_invoices_freeze_checkout_currency(): void
    {
        $user = $this->makeClient();
        $product = $this->makeProduct();
        $base = Currency::baseCode();

        // No currency chosen: the default display currency (base here).
        $order = app(BillingService::class)->createOrder($user, [
            ['product_id' => $product->id, 'cycle' => 'monthly'],
        ]);

        $this->assertEquals($base, $order->currency);
        $invoice = $order->invoices()->latest()->firstOrFail();
        $this->assertEquals($base, $invoice->currency);
        $this->assertEquals(100.0, (float) $invoice->total);

        // Explicit active currency: amounts freeze in that currency at
        // today's rate (100 USD base → 4,800 EGP at 48), with the base
        // amounts kept in meta for reporting.
        $order2 = app(BillingService::class)->createOrder($user, [
            ['product_id' => $product->id, 'cycle' => 'monthly'],
        ], null, 'EGP');

        $invoice2 = $order2->invoices()->latest()->firstOrFail();
        $this->assertEquals('EGP', $order2->currency);
        $this->assertEquals('EGP', $invoice2->currency);
        $this->assertEquals(4800.0, (float) $invoice2->total);
        $this->assertEquals(100.0, (float) $invoice2->meta['fx']['base']['total']);
        $this->assertEquals(48.0, (float) $invoice2->meta['fx']['rate']);

        // Unknown codes fall back to the resolved display currency.
        $order3 = app(BillingService::class)->createOrder($user, [
            ['product_id' => $product->id, 'cycle' => 'monthly'],
        ], null, 'XXX');

        $this->assertEquals($base, $order3->currency);
    }

    public function test_money_falls_back_when_session_currency_is_stale(): void
    {
        $this->withSession(['currency' => 'EGP']);
        $this->assertEquals('4,800.00 EGP', BillingService::money(100));

        // Admin disables EGP while the visitor still has it in session.
        Currency::query()->where('code', 'EGP')->update(['active' => false]);
        Currency::clearCache();

        $this->assertEquals('100.00 USD', BillingService::money(100));
        $this->assertEquals('USD', Currency::resolveDisplayCode('EGP'));
    }

    public function test_currency_switch_is_case_insensitive(): void
    {
        $this->get(route('currency.switch', 'egp'))->assertRedirect();
        $this->assertEquals('EGP', session('currency'));
    }

    public function test_base_currency_cannot_be_disabled(): void
    {
        $admin = $this->makeAdmin();
        $base = Currency::query()->where('code', Currency::baseCode())->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.settings.currencies.toggle', $base))
            ->assertRedirect();

        $this->assertTrue($base->fresh()->active);
    }

    public function test_zero_rate_currency_is_rejected(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->post(route('admin.settings.currencies.store'), [
            'code' => 'FREE', 'name' => 'Free Money', 'symbol' => 'F', 'rate' => 0,
        ])->assertSessionHasErrors('rate');

        $this->assertFalse(Currency::query()->where('code', 'FREE')->exists());
    }

    public function test_currency_code_is_uppercased_on_create(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->post(route('admin.settings.currencies.store'), [
            'code' => 'sar', 'name' => 'Saudi Riyal', 'symbol' => 'ر.س', 'rate' => 3.75,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertTrue(Currency::query()->where('code', 'SAR')->exists());
        $this->assertFalse(Currency::query()->where('code', 'sar')->exists());
    }

    public function test_gateway_units_respect_zero_decimal_currencies(): void
    {
        $this->assertEquals(10000, Currency::gatewayUnits(100, 'USD'));
        $this->assertEquals(100, Currency::gatewayUnits(100, 'JPY'));
        $this->assertEquals('100.00', Currency::gatewayValue(100, 'USD'));
        $this->assertEquals('100', Currency::gatewayValue(100, 'JPY'));
    }

    public function test_convert_to_base_round_trip(): void
    {
        $this->assertEquals(100.0, Currency::convertToBase(4800, 'EGP'));
        $this->assertEquals(4800.0, Currency::convertFromBase(100, 'EGP'));
    }

    public function test_wallet_topup_invoices_in_display_currency(): void
    {
        $user = $this->makeClient();

        // 4,800 EGP typed by the visitor → an EGP invoice for exactly
        // that amount (the credit lands in the EGP wallet 1:1).
        $this->actingAs($user)->withSession(['currency' => 'EGP'])
            ->post(route('wallet.topup'), ['amount' => 4800])
            ->assertStatus(422); // no gateway configured in tests — invoice still created

        $invoice = $user->invoices()->latest()->firstOrFail();
        $this->assertEquals(4800.0, (float) $invoice->total);
        $this->assertEquals('EGP', $invoice->currency);
    }

    public function test_customer_pages_show_display_currency(): void
    {
        $user = $this->makeClient();
        $user->forceFill(['balance' => 100])->save();
        app(WalletService::class)->credit($user, 4800, WalletTransaction::REASON_TOPUP, null, 'EGP');
        $product = $this->makeProduct();

        $order = app(BillingService::class)->createOrder($user, [
            ['product_id' => $product->id, 'cycle' => 'monthly'],
        ]);
        $invoice = $order->invoices()->latest()->firstOrFail();
        $this->assertEquals('USD', $invoice->currency);

        $session = ['currency' => 'EGP'];
        $client = $this->actingAs($user)->withSession($session);

        // Dashboard: due total (base-equivalent shown in EGP) + the EGP
        // wallet balance that the visitor would actually spend.
        $client->get(route('dashboard'))->assertOk()
            ->assertSee('4,800.00 EGP', false);

        // Wallet: EGP balance primary, USD balance listed alongside.
        $client->get(route('wallet.index'))->assertOk()
            ->assertSee('4,800.00 EGP', false)
            ->assertSee('100.00 USD', false);

        // Invoice page: exact invoice-currency amount primary, with
        // the display-currency equivalent as a secondary note.
        $client->get(route('invoices.show', $invoice))->assertOk()
            ->assertSee('100.00 USD', false)
            ->assertSee('4,800.00 EGP', false);
    }

    public function test_checkout_shows_amount_that_will_be_charged(): void
    {
        $user = $this->makeClient();
        $product = $this->makeProduct();

        $this->actingAs($user)->withSession(['currency' => 'EGP'])
            ->post(route('cart.add', $product), ['cycle' => 'monthly'])
            ->assertRedirect(route('cart.index'));

        // The checkout total IS the charged amount now (the invoice
        // freezes in EGP), so no separate base "exact" figure appears.
        $this->actingAs($user)->withSession(['currency' => 'EGP'])
            ->get(route('checkout.index'))->assertOk()
            ->assertSee('4,800.00 EGP', false)
            ->assertDontSee('100.00 USD', false);
    }

    public function test_dual_helper(): void
    {
        $this->withSession(['currency' => 'EGP']);
        $dual = BillingService::dual(100);

        $this->assertEquals('4,800.00 EGP', $dual['display']);
        $this->assertEquals('100.00 USD', $dual['exact']);
        $this->assertFalse($dual['same']);

        $this->assertEquals('100.00 USD', BillingService::exact(100));
    }
}
