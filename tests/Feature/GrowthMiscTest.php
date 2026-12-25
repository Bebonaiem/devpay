<?php

namespace Tests\Feature;

use App\Mail\DevliopayMail;
use App\Models\Cart;
use App\Models\Product;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Services\BillingService;
use App\Services\ProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GrowthMiscTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $client;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'client'] as $role) {
            Role::findOrCreate($role);
        }

        $this->admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole('admin');

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');
    }

    public function test_abandoned_cart_reminder_once(): void
    {
        Mail::fake();

        $cart = Cart::query()->create([
            'user_id' => $this->client->id,
            'payload' => [['product_id' => 1, 'cycle' => 'monthly', 'meta' => []]],
        ]);
        Cart::query()->whereKey($cart->id)->update([
            'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2),
        ]);

        $this->artisan('billing:abandoned-carts')->assertSuccessful();

        Mail::assertQueued(DevliopayMail::class, fn ($m) => $m->tag === 'CART');
        $this->assertNotNull(Cart::first()->reminded_at);

        Mail::fake();
        $this->artisan('billing:abandoned-carts')->assertSuccessful();
        Mail::assertNothingSent();
    }

    public function test_full_node_refuses_provisioning(): void
    {
        Setting::set('server.pterodactyl.url', 'https://panel.test');
        Setting::set('server.pterodactyl.key', 'ptla_fake');

        Http::fake(function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if (preg_match('#/nodes/(\d+)$#', $path)) {
                return Http::response(['data' => ['attributes' => [
                    'id' => 2, 'name' => 'Full Node',
                    'memory' => 8192, 'disk' => 100000,
                    'allocated_resources' => ['memory' => 8192, 'disk' => 100000],
                ]]], 200);
            }

            return Http::response(['data' => []], 200);
        });

        $product = Product::query()->create([
            'slug' => 'big', 'name' => ['en' => 'Big'],
            'server_type' => 'pterodactyl', 'active' => true,
            'settings' => ['egg_id' => 3, 'node_id' => 2, 'memory' => 1024, 'disk' => 5120],
        ]);

        $service = Service::query()->create([
            'user_id' => $this->client->id, 'product_id' => $product->id,
            'cycle' => 'monthly', 'status' => Service::STATUS_PENDING,
            'server_type' => 'pterodactyl',
            'properties' => $product->settings,
            'expires_at' => now()->addMonth(),
        ]);

        app(ProvisioningService::class)->createServer($service);

        // Refused: still pending, nothing linked.
        $this->assertEquals(Service::STATUS_PENDING, $service->fresh()->status);
        $this->assertNull($service->fresh()->ptero_server_id);
    }

    public function test_staff_2fa_enforcement(): void
    {
        Setting::set('security.require_staff_2fa', '1');

        // Staff without 2FA is bounced to the security page.
        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertRedirect(route('security.index'));

        // With 2FA they pass.
        $secret = (new Google2FA)->generateSecretKey();
        $this->admin->forceFill([
            'two_factor_secret' => $secret, 'two_factor_confirmed_at' => now(),
        ])->save();

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();
    }

    public function test_health_page(): void
    {
        $this->actingAs($this->admin)->get(route('admin.health.index'))
            ->assertOk()
            ->assertSee('System health', false);
    }

    public function test_sitemap_and_meta_settings(): void
    {
        $product = Product::query()->create([
            'slug' => 'map-me', 'name' => ['en' => 'Map Me'],
            'server_type' => 'none', 'active' => true,
        ]);

        $xml = $this->get(route('sitemap'))->assertOk()->getContent();
        $this->assertStringContainsString('/shop/map-me', $xml);

        $this->actingAs($this->admin)->put(route('admin.settings.update'), [
            'site' => ['meta_title' => 'Best Host', 'meta_description' => 'Cheap fast servers'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('<title>Best Host - Home</title>', $html);
        $this->assertStringContainsString('Cheap fast servers', $html);
    }

    public function test_settings_form_actually_persists(): void
    {
        $this->seed();

        // Nested params, exactly like a real browser submits site[name].
        $this->actingAs($this->admin)->put(route('admin.settings.update'), [
            'site' => ['name' => 'My Host', 'currency' => 'USD'],
            'referral' => ['percent' => 15],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEquals('My Host', Setting::get('site.name'));
        $this->assertEquals('15', Setting::get('referral.percent'));
    }

    public function test_smtp_driver_requires_host_port_and_from_address(): void
    {
        $this->actingAs($this->admin)->put(route('admin.settings.update'), [
            'mail' => ['driver' => 'smtp'],
        ])->assertSessionHasErrors(['mail.host', 'mail.port', 'mail.from_address']);

        $this->actingAs($this->admin)->put(route('admin.settings.update'), [
            'mail' => [
                'driver' => 'smtp',
                'host' => 'smtp.example.com',
                'port' => 587,
                'from_address' => 'billing@example.com',
                'from_name' => 'Devliopay',
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEquals('smtp', Setting::get('mail.driver'));
        $this->assertEquals('smtp.example.com', Setting::get('mail.host'));

        // Switching back to log needs no SMTP fields.
        $this->actingAs($this->admin)->put(route('admin.settings.update'), [
            'mail' => ['driver' => 'log', 'host' => '', 'port' => '', 'from_address' => ''],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEquals('log', Setting::get('mail.driver'));
    }

    public function test_currency_switch_and_display(): void
    {
        $this->seed();

        // EGP preset: 48 per USD.
        $response = $this->get(route('currency.switch', 'EGP'))->assertRedirect();
        $this->assertEquals('EGP', session('currency'));

        $this->assertEquals('4,800.00 EGP', BillingService::money(100));

        $this->get(route('currency.switch', 'XX'))->assertNotFound();
    }
}
