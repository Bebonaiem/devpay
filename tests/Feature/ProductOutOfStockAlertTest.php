<?php

namespace Tests\Feature;

use App\Models\EmailLog;
use App\Models\Product;
use App\Models\User;
use App\Services\BillingService;
use App\Services\ProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductOutOfStockAlertTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected User $admin;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');
        Role::findOrCreate('admin');

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');

        $this->admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole('admin');

        $this->product = Product::query()->create([
            'slug' => 'plan', 'name' => ['en' => 'Plan', 'ar' => 'باقة'],
            'server_type' => 'none', 'setup_fee' => 0, 'active' => true,
        ]);
        $this->product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        Mail::fake();
    }

    protected function buyOne(): void
    {
        $order = app(BillingService::class)->createOrder($this->client, [
            ['product_id' => $this->product->id, 'cycle' => 'monthly'],
        ]);
        $invoice = $order->invoices()->latest()->firstOrFail();

        app(BillingService::class)->markInvoicePaid($invoice, 'manual', 'txn-'.uniqid());
    }

    public function test_last_unit_sale_alerts_admins_only(): void
    {
        $this->product->update(['stock' => 1]);

        $this->buyOne();

        $this->assertEquals(0, $this->product->fresh()->stock);

        $logs = EmailLog::query()->where('event', 'product.out_of_stock')->get();
        $this->assertCount(1, $logs);
        $this->assertEquals($this->admin->email, $logs->first()->to_email);
    }

    public function test_sale_above_zero_sends_no_alert(): void
    {
        $this->product->update(['stock' => 2]);

        $this->buyOne();

        $this->assertEquals(1, $this->product->fresh()->stock);
        $this->assertEquals(0, EmailLog::query()->where('event', 'product.out_of_stock')->count());
    }

    public function test_unlimited_stock_never_alerts(): void
    {
        $this->buyOne();

        $this->assertNull($this->product->fresh()->stock);
        $this->assertEquals(0, EmailLog::query()->where('event', 'product.out_of_stock')->count());
    }

    public function test_admin_products_index_shows_stock_state(): void
    {
        $this->product->update(['stock' => 0]);
        $unlimited = Product::query()->create([
            'slug' => 'open-plan', 'name' => ['en' => 'Open Plan', 'ar' => 'باقة مفتوحة'],
            'server_type' => 'none', 'active' => true,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Stock')
            ->assertSee('Out of stock')
            ->assertSee('Unlimited');

        $this->assertNotNull($unlimited);
    }

    public function test_upgrade_onto_last_unit_alerts_for_target_product(): void
    {
        $this->product->update(['stock' => 1]);
        $this->buyOne();

        // The purchase itself alerted for the source product.
        $this->assertEquals(1, EmailLog::query()->where('event', 'product.out_of_stock')->count());

        $bigger = Product::query()->create([
            'slug' => 'stock-big', 'name' => ['en' => 'Big', 'ar' => 'كبير'],
            'server_type' => 'none', 'active' => true, 'stock' => 1, 'settings' => [],
        ]);
        $bigger->prices()->create(['cycle' => 'monthly', 'price' => 200]);

        $service = $this->client->services()->latest('id')->firstOrFail();

        $this->assertTrue(app(ProvisioningService::class)->upgradeServerNow($service, $bigger));

        $this->assertEquals(0, $bigger->fresh()->stock);
        $this->assertEquals(1, $this->product->fresh()->stock);

        $logs = EmailLog::query()->where('event', 'product.out_of_stock')->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertStringContainsString('Big', $logs->last()->subject);
    }

    public function test_upgrade_with_stock_remaining_sends_no_new_alert(): void
    {
        $this->product->update(['stock' => 5]);
        $this->buyOne();

        $bigger = Product::query()->create([
            'slug' => 'stock-big', 'name' => ['en' => 'Big', 'ar' => 'كبير'],
            'server_type' => 'none', 'active' => true, 'stock' => 5, 'settings' => [],
        ]);
        $bigger->prices()->create(['cycle' => 'monthly', 'price' => 200]);

        $service = $this->client->services()->latest('id')->firstOrFail();

        $this->assertTrue(app(ProvisioningService::class)->upgradeServerNow($service, $bigger));

        $this->assertEquals(4, $bigger->fresh()->stock);
        $this->assertEquals(0, EmailLog::query()->where('event', 'product.out_of_stock')->count());
    }

    public function test_sidebar_badge_counts_low_stock_active_products(): void
    {
        $make = function (string $slug, ?int $stock, bool $active) {
            return Product::query()->create([
                'slug' => $slug, 'name' => ['en' => $slug, 'ar' => $slug],
                'server_type' => 'none', 'active' => $active, 'stock' => $stock,
            ]);
        };

        $make('empty-plan', 0, true);
        $make('low-plan', 5, true);
        $make('healthy-plan', 6, true);
        $make('hidden-empty', 0, false);
        $make('open-plan', null, true);

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('<span class="nav-badge">2</span>', false);
    }

    public function test_out_of_stock_template_is_seeded(): void
    {
        $this->assertDatabaseHas('notification_templates', ['event' => 'product.out_of_stock']);
    }
}
