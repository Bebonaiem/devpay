<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Product;
use App\Models\TaxRule;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');
    }

    protected function makeProduct(float $monthly = 100, float $setup = 20): Product
    {
        $product = Product::query()->create([
            'slug' => 'test-plan',
            'name' => ['ar' => 'باقة تجريبية', 'en' => 'Test Plan'],
            'server_type' => 'none',
            'setup_fee' => $setup,
            'active' => true,
        ]);
        $product->prices()->create(['cycle' => 'monthly', 'price' => $monthly]);

        return $product;
    }

    public function test_quote_applies_coupon_and_tax(): void
    {
        $product = $this->makeProduct();

        Coupon::query()->create([
            'code' => 'SAVE10', 'type' => 'percent', 'value' => 10,
            'scope' => 'all', 'active' => true,
        ]);

        TaxRule::query()->create([
            'country' => 'EG', 'name' => 'VAT', 'rate' => 14, 'active' => true,
        ]);

        $billing = app(BillingService::class);
        $quote = $billing->quote(
            [['product_id' => $product->id, 'cycle' => 'monthly']],
            'SAVE10',
            'EG'
        );

        // 100 - 10% = 90, +20 setup = 110, +14% tax = 15.4 → 125.4
        $this->assertEquals(100.0, $quote['subtotal']);
        $this->assertEquals(20.0, $quote['setup_fee']);
        $this->assertEquals(10.0, $quote['discount']);
        $this->assertEquals(15.4, $quote['tax']);
        $this->assertEquals(125.4, $quote['total']);
    }

    public function test_full_wallet_payment_provisions_service(): void
    {
        $product = $this->makeProduct();

        $user = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com',
            'password' => 'password', 'balance' => 500, 'country' => 'US', 'email_verified_at' => now(),
        ]);
        $user->assignRole('client');

        $billing = app(BillingService::class);
        $order = $billing->createOrder($user, [
            ['product_id' => $product->id, 'cycle' => 'monthly'],
        ]);

        $invoice = $order->invoices()->latest()->firstOrFail();

        $this->assertTrue($billing->payWithWallet($user->fresh(), $invoice));

        $this->assertEquals('paid', $invoice->fresh()->status);
        $this->assertEquals('active', $user->services()->first()->status);
    }

    public function test_expired_coupon_is_ignored(): void
    {
        $product = $this->makeProduct();

        Coupon::query()->create([
            'code' => 'OLD', 'type' => 'percent', 'value' => 50,
            'scope' => 'all', 'active' => true,
            'expires_at' => now()->subDay(),
        ]);

        $quote = app(BillingService::class)->quote(
            [['product_id' => $product->id, 'cycle' => 'monthly']],
            'OLD'
        );

        $this->assertEquals(0.0, $quote['discount']);
        $this->assertNull($quote['coupon']);
    }

    public function test_scoped_coupon_discounts_only_its_product(): void
    {
        $eligible = $this->makeProduct();

        $other = Product::query()->create([
            'slug' => 'other-plan',
            'name' => ['ar' => 'أخرى', 'en' => 'Other'],
            'server_type' => 'none',
            'setup_fee' => 0,
            'active' => true,
        ]);
        $other->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        $coupon = Coupon::query()->create([
            'code' => 'ONLYONE', 'type' => 'percent', 'value' => 50,
            'scope' => 'product', 'active' => true,
        ]);
        $coupon->products()->attach($eligible->id);

        $billing = app(BillingService::class);

        // Cart with both products: 50% off only the eligible 100.
        $quote = $billing->quote([
            ['product_id' => $eligible->id, 'cycle' => 'monthly'],
            ['product_id' => $other->id, 'cycle' => 'monthly'],
        ], 'ONLYONE');

        $this->assertEquals(50.0, $quote['discount']);

        // Cart with only the other product: no discount at all.
        $quote = $billing->quote([
            ['product_id' => $other->id, 'cycle' => 'monthly'],
        ], 'ONLYONE');

        $this->assertEquals(0.0, $quote['discount']);
    }

    public function test_coupon_form_shows_product_dropdown(): void
    {
        Role::findOrCreate('admin');

        $admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin2@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $admin->assignRole('admin');

        $product = $this->makeProduct();

        $html = $this->actingAs($admin)->get(route('admin.coupons.create'))->assertOk()->getContent();

        $this->assertStringContainsString('name="product_id"', $html);
        $this->assertStringContainsString('value="'.$product->id.'"', $html);
        $this->assertStringContainsString('id="coupon-scope"', $html);
    }

    public function test_scoped_coupon_requires_product(): void
    {
        Role::findOrCreate('admin');

        $admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin3@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $admin->assignRole('admin');

        $this->actingAs($admin)->post(route('admin.coupons.store'), [
            'code' => 'NOPROD', 'type' => 'percent', 'value' => 10,
            'scope' => 'product',
        ])->assertSessionHasErrors('product_id');
    }
}
