<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Product;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CouponGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin');
        Role::findOrCreate('support');
        Role::findOrCreate('client');

        $this->admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole('admin');
    }

    public function test_admin_generates_batch_of_unique_codes(): void
    {
        $response = $this->actingAs($this->admin)
            ->post(route('admin.coupons.generate'), [
                'prefix' => 'sale',
                'count' => 5,
                'type' => 'percent',
                'value' => 10,
                'max_uses' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Generated 5 coupon codes.');

        $codes = session('generated_coupons');
        $this->assertCount(5, $codes);
        $this->assertCount(5, array_unique($codes));

        foreach ($codes as $code) {
            $this->assertStringStartsWith('SALE-', $code);
        }

        $this->assertEquals(5, Coupon::query()->where('scope', 'all')->where('type', 'percent')->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'coupon.codes_generated']);
    }

    public function test_generated_codes_are_shown_once_on_index(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.coupons.generate'), [
                'count' => 2, 'type' => 'fixed', 'value' => 5,
            ])
            ->assertRedirect();

        $code = session('generated_coupons')[0];

        $this->actingAs($this->admin)
            ->get(route('admin.coupons.index'))
            ->assertOk()
            ->assertSee($code);
    }

    public function test_generated_coupon_actually_discounts_a_quote(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.coupons.generate'), [
                'prefix' => 'SAVE', 'count' => 1, 'type' => 'percent', 'value' => 10,
            ])
            ->assertRedirect();

        $code = session('generated_coupons')[0];

        $product = Product::query()->create([
            'slug' => 'gen-plan', 'name' => ['en' => 'Gen Plan'],
            'server_type' => 'none', 'active' => true,
        ]);
        $product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        $quote = app(BillingService::class)->quote([
            ['product_id' => $product->id, 'cycle' => 'monthly'],
        ], $code);

        $this->assertEquals(10.0, $quote['discount']);
    }

    public function test_generation_validation(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.coupons.generate'), ['count' => 0, 'type' => 'percent', 'value' => 10])
            ->assertSessionHasErrors('count');

        $this->actingAs($this->admin)
            ->post(route('admin.coupons.generate'), ['count' => 101, 'type' => 'percent', 'value' => 10])
            ->assertSessionHasErrors('count');

        $this->actingAs($this->admin)
            ->post(route('admin.coupons.generate'), ['count' => 1, 'type' => 'percent', 'value' => 150])
            ->assertSessionHasErrors('value');

        $this->actingAs($this->admin)
            ->post(route('admin.coupons.generate'), ['prefix' => 'bad prefix!', 'count' => 1, 'type' => 'percent', 'value' => 10])
            ->assertSessionHasErrors('prefix');

        $this->assertEquals(0, Coupon::query()->count());
    }

    public function test_support_cannot_generate_codes(): void
    {
        $support = User::query()->create([
            'name' => 'Support', 'email' => 'support@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $support->assignRole('support');

        $this->actingAs($support)
            ->post(route('admin.coupons.generate'), ['count' => 1, 'type' => 'percent', 'value' => 10])
            ->assertForbidden();

        $this->assertEquals(0, Coupon::query()->count());
    }
}
