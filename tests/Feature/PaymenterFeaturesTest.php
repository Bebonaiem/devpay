<?php

namespace Tests\Feature;

use App\Models\ConfigOption;
use App\Models\Coupon;
use App\Models\NotificationPreference;
use App\Models\NotificationTemplate;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use App\Services\BillingService;
use App\Services\NotificationService;
use App\Services\ServerManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PaymenterFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');
    }

    protected function makeProduct(string $slug = 'plan'): Product
    {
        $product = Product::query()->create([
            'slug' => $slug,
            'name' => ['ar' => 'باقة', 'en' => 'Plan'],
            'server_type' => 'none',
            'active' => true,
        ]);
        $product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        return $product;
    }

    protected function makeClient(string $email = 'client@test.com'): User
    {
        $user = User::query()->create([
            'name' => 'Client', 'email' => $email, 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $user->assignRole('client');

        return $user;
    }

    public function test_paid_invoice_stores_snapshot(): void
    {
        $product = $this->makeProduct();
        $user = $this->makeClient();

        $billing = app(BillingService::class);
        $order = $billing->createOrder($user, [['product_id' => $product->id, 'cycle' => 'monthly']]);
        $invoice = $order->invoices()->latest()->firstOrFail();

        $billing->markInvoicePaid($invoice, 'wallet', 'w-test-1', []);

        $snapshot = $invoice->fresh()->snapshot();

        $this->assertEquals('client@test.com', $snapshot['user']['email']);
        $this->assertEquals(100.0, $snapshot['totals']['subtotal']);
        $this->assertEquals('wallet', $snapshot['gateway']);
    }

    public function test_coupon_per_user_limit_is_enforced(): void
    {
        $product = $this->makeProduct();
        $user = $this->makeClient();

        $coupon = Coupon::query()->create([
            'code' => 'ONCE', 'type' => 'percent', 'value' => 10,
            'scope' => 'all', 'active' => true, 'max_uses_per_user' => 1,
        ]);

        $billing = app(BillingService::class);
        $order = $billing->createOrder($user, [['product_id' => $product->id, 'cycle' => 'monthly']], 'ONCE');
        $billing->markInvoicePaid($order->invoices()->latest()->firstOrFail(), 'wallet', 'w-1', []);

        $this->assertTrue($coupon->fresh()->hasExceededMaxUsesPerUser($user->id));

        $this->expectException(HttpException::class);
        $billing->createOrder($user, [['product_id' => $product->id, 'cycle' => 'monthly']], 'ONCE');
    }

    public function test_ticket_accepts_service_and_department(): void
    {
        $product = $this->makeProduct();
        $user = $this->makeClient();

        $service = Service::query()->create([
            'user_id' => $user->id, 'product_id' => $product->id,
            'cycle' => 'monthly', 'status' => Service::STATUS_ACTIVE,
            'server_type' => 'none', 'expires_at' => now()->addMonth(),
        ]);

        $this->actingAs($user)->post(route('tickets.store'), [
            'subject' => 'Help', 'priority' => 'high', 'message' => 'Down',
            'service_id' => $service->id, 'department' => 'technical',
        ])->assertRedirect();

        $ticket = $user->tickets()->latest()->firstOrFail();
        $this->assertEquals($service->id, $ticket->service_id);
        $this->assertEquals('technical', $ticket->department);
    }

    public function test_api_token_supports_expiry_and_abilities(): void
    {
        $user = $this->makeClient();
        $this->actingAs($user);

        $this->post(route('api-tokens.store'), [
            'name' => 'Bot', 'abilities' => ['services:read'], 'expires' => '30days',
        ])->assertRedirect();

        $token = $user->tokens()->firstOrFail();
        $this->assertEquals('Bot', $token->name);
        $this->assertContains('services:read', $token->abilities);
        $this->assertNotNull($token->expires_at);
    }

    public function test_coupon_covers_multiple_products(): void
    {
        $eligible = $this->makeProduct('plan-a');
        $alsoEligible = $this->makeProduct('plan-b');
        $other = $this->makeProduct('plan-c');

        $coupon = Coupon::query()->create([
            'code' => 'MULTI', 'type' => 'percent', 'value' => 50,
            'scope' => 'product', 'product_id' => $eligible->id, 'active' => true,
        ]);
        $coupon->products()->sync([$alsoEligible->id]);

        $billing = app(BillingService::class);

        $quote = $billing->quote([
            ['product_id' => $eligible->id, 'cycle' => 'monthly'],
            ['product_id' => $alsoEligible->id, 'cycle' => 'monthly'],
            ['product_id' => $other->id, 'cycle' => 'monthly'],
        ], 'MULTI');

        // 50% of the two covered 100s, nothing off the third.
        $this->assertEquals(100.0, $quote['discount']);
    }

    public function test_recurring_coupon_discounts_renewals(): void
    {
        $product = $this->makeProduct();
        $user = $this->makeClient();

        $coupon = Coupon::query()->create([
            'code' => 'FOREVER10', 'type' => 'percent', 'value' => 10,
            'scope' => 'all', 'active' => true, 'recurring' => true,
        ]);

        $billing = app(BillingService::class);
        $order = $billing->createOrder($user, [['product_id' => $product->id, 'cycle' => 'monthly']], 'FOREVER10');
        $billing->markInvoicePaid($order->invoices()->latest()->firstOrFail(), 'wallet', 'w-r1', []);

        $service = $user->services()->firstOrFail();
        $this->assertEquals($coupon->id, $service->coupon_id);

        $renewal = $billing->createRenewalInvoice($service->fresh());

        $this->assertEquals(10.0, $renewal->discount);
        $this->assertEquals($coupon->id, $renewal->coupon_id);
    }

    public function test_config_options_price_the_quote(): void
    {
        $product = $this->makeProduct();
        $user = $this->makeClient();

        $option = ConfigOption::query()->create([
            'name' => ['ar' => 'رام إضافية', 'en' => 'Extra RAM'],
            'type' => 'select',
            'values' => [
                ['key' => 'ram2', 'label' => '+2GB', 'price' => 20, 'setup' => 5],
            ],
            'required' => false,
            'active' => true,
        ]);
        $option->products()->sync([$product->id]);

        $billing = app(BillingService::class);
        $quote = $billing->quote([[
            'product_id' => $product->id, 'cycle' => 'monthly',
            'options' => [['option_id' => $option->id, 'value' => 'ram2']],
        ]]);

        $this->assertEquals(120.0, $quote['subtotal']);
        $this->assertEquals(5.0, $quote['setup_fee']);

        $order = $billing->createOrder($user, [[
            'product_id' => $product->id, 'cycle' => 'monthly',
            'options' => [['option_id' => $option->id, 'value' => 'ram2']],
        ]]);
        $billing->markInvoicePaid($order->invoices()->latest()->firstOrFail(), 'wallet', 'w-o1', []);

        $service = $user->services()->firstOrFail();
        $this->assertEquals(1, $service->serviceConfigs()->count());
        $this->assertEquals(20.0, (float) $service->serviceConfigs()->first()->price);

        $renewal = $billing->createRenewalInvoice($service->fresh());
        $this->assertEquals(120.0, (float) $renewal->subtotal);
    }

    public function test_notification_preference_disables_mail(): void
    {
        $user = $this->makeClient();
        $this->actingAs($user);

        $this->post(route('notifications.update'), [
            'prefs' => [
                ['event' => 'invoice.paid', 'mail' => false, 'channels' => false],
            ],
        ])->assertRedirect();

        $pref = NotificationPreference::query()
            ->where('user_id', $user->id)->where('event', 'invoice.paid')->firstOrFail();

        $this->assertFalse((bool) $pref->mail_enabled);
        $this->assertFalse((bool) $pref->channels_enabled);

        // Disabled template silences the event entirely.
        $template = NotificationTemplate::query()->where('event', 'cart.abandoned')->firstOrFail();
        $template->update(['active' => false]);

        Mail::fake();
        app(NotificationService::class)->send('cart.abandoned', $user, ['count' => 2]);
        Mail::assertNothingSent();
    }

    public function test_game_server_contract_has_test_connection(): void
    {
        $driver = app(ServerManager::class)->find('pterodactyl');

        $this->assertTrue(method_exists($driver, 'testConnection'));

        $result = $driver->testConnection();

        // No panel configured in testing: must fail gracefully, never throw.
        $this->assertFalse($result['ok']);
        $this->assertNotEmpty($result['message']);
    }
}
