<?php

namespace Tests\Feature;

use App\Models\CancellationRequest;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PagesTest extends TestCase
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

        $product = Product::query()->create([
            'slug' => 'starter', 'name' => ['ar' => 'باقة', 'en' => 'Starter'],
            'server_type' => 'none', 'active' => true,
        ]);
        $product->prices()->create(['cycle' => 'monthly', 'price' => 50]);
    }

    public function test_admin_pages_render(): void
    {
        $this->actingAs($this->admin);

        foreach ([
            'admin.dashboard', 'admin.products.index', 'admin.products.create',
            'admin.orders.index', 'admin.invoices.index', 'admin.services.index',
            'admin.users.index', 'admin.coupons.index', 'admin.coupons.create',
            'admin.tickets.index', 'admin.announcements.index', 'admin.announcements.create',
            'admin.gateways.index', 'admin.servers.index', 'admin.themes.index',
            'admin.settings.index', 'admin.logs.index',
        ] as $route) {
            $this->get(route($route))->assertOk($route);
        }
    }

    public function test_client_shop_flow_renders(): void
    {
        $this->get('/')->assertOk()->assertDontSee('data-profile', false);

        // Themed language dropdown (no native select).
        $this->get('/')->assertSee('data-lang', false);
        $this->assertStringNotContainsString(
            '<select class="langbtn"',
            $this->get('/')->getContent()
        );
        $this->actingAs($this->client);

        $this->get(route('dashboard'))->assertOk()->assertSee('data-profile', false)->assertSee('accside', false);
        $this->get(route('shop.index'))->assertOk();
        $this->get(route('shop.show', 'starter'))->assertOk();
        $this->get(route('cart.index'))->assertOk();
        $this->post(route('cart.add', Product::first()), ['cycle' => 'monthly'])->assertRedirect();
        $this->get(route('checkout.index'))->assertOk();
        $this->get(route('invoices.index'))->assertOk();
        $this->get(route('services.index'))->assertOk();
        $this->get(route('wallet.index'))->assertOk();
        $this->get(route('wallet.cards'))->assertOk();
        $this->get(route('tickets.index'))->assertOk();
        $this->get(route('tickets.create'))->assertOk();
        $this->get(route('status'))->assertOk();
    }

    public function test_guests_cannot_open_admin(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->actingAs($this->client);
        $this->get(route('admin.dashboard'))->assertForbidden();
    }

    /**
     * Only one sidebar link may be active at a time.
     */
    public function test_single_active_sidebar_link(): void
    {
        $this->actingAs($this->client);

        foreach ([route('tickets.create'), route('tickets.index')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $start = strpos($html, '<aside class="accside"');
            $end = strpos($html, '</aside>', (int) $start);
            $sidebar = substr($html, (int) $start, (int) $end - (int) $start);
            $this->assertEquals(1, substr_count($sidebar, 'acc-link on'), $url);
        }
    }

    public function test_account_shell_is_identical_everywhere(): void
    {
        $this->actingAs($this->client);

        $shells = [];

        foreach ([
            'dashboard' => route('dashboard'),
            'services' => route('services.index'),
            'invoices' => route('invoices.index'),
            'wallet' => route('wallet.index'),
            'tickets' => route('tickets.index'),
        ] as $key => $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $start = strpos($html, '<div class="wrap acc">');
            $end = strpos($html, '<main class="accmain">');
            $this->assertNotFalse($start, "shell missing on {$key}");
            $this->assertNotFalse($end, "accmain missing on {$key}");
            $shells[$key] = substr($html, $start, $end - $start);
        }

        $first = reset($shells);

        foreach ($shells as $key => $shell) {
            // Active-link highlighting is the ONLY allowed difference.
            $norm = str_replace(['acc-link on"', 'acc-link "'], 'acc-link X"', $shell);
            $normFirst = str_replace(['acc-link on"', 'acc-link "'], 'acc-link X"', $first);
            $this->assertEquals($normFirst, $norm, "shell differs on {$key}");
        }
    }

    public function test_admin_search_filters_lists(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('admin.invoices.index', ['q' => 'paid']))->assertOk();
        $this->get(route('admin.services.index', ['q' => 'active']))->assertOk();
        $this->get(route('admin.users.index', ['q' => $this->client->email]))->assertOk()
            ->assertSee($this->client->email);
    }

    public function test_currencies_preset_and_dropdown(): void
    {
        $this->seed();

        $this->assertEquals(['EGP', 'EUR', 'USD'], Currency::query()->orderBy('code')->pluck('code')->all());

        $html = $this->actingAs($this->admin)->get(route('admin.settings.index'))->assertOk()->getContent();
        $this->assertStringContainsString('name="site[currency]"', $html);
        $this->assertStringContainsString('EGP', $html);
        $this->assertStringContainsString('EUR', $html);
        $this->assertStringNotContainsString('SAR', $html);
    }

    public function test_product_form_has_panel_dropdowns(): void
    {
        Setting::set('server.pterodactyl.url', 'https://panel.test');
        Setting::set('server.pterodactyl.key', 'ptla_fake');
        Setting::set('server.pterodactyl.enabled', '1');

        Http::fake(function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if (str_contains($path, '/nests')) {
                return Http::response(['data' => [
                    ['attributes' => ['id' => 1, 'name' => 'Minecraft']],
                ]], 200);
            }

            if (str_contains($path, '/nodes')) {
                return Http::response(['data' => [
                    ['attributes' => ['id' => 1, 'name' => 'node-1']],
                ]], 200);
            }

            if (str_contains($path, '/locations')) {
                return Http::response(['data' => [
                    ['attributes' => ['id' => 1, 'short' => 'US', 'name' => 'United States']],
                ]], 200);
            }

            return Http::response(['data' => []], 200);
        });

        $html = $this->actingAs($this->admin)
            ->get(route('admin.products.create', ['server_type' => 'pterodactyl']))
            ->assertOk()
            ->getContent();

        foreach (['f-nest_id', 'f-egg_id', 'f-node_id', 'f-location_ids', 'f-port_array'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }

        // Docker/startup come from the panel egg and the allocation is
        // auto-assigned by the node — none of them are form fields.
        $this->assertStringNotContainsString('id="f-allocation"', $html);
        $this->assertStringNotContainsString('settings[docker_image]', $html);
        $this->assertStringNotContainsString('settings[startup]', $html);
    }

    public function test_page_titles_prefix_meta_title(): void
    {
        Setting::set('site.meta_title', 'My Brand');

        $this->actingAs($this->client)
            ->get(route('shop.index'))
            ->assertOk()
            ->assertSee('<title>My Brand - Shop</title>', false);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<title>My Brand - Home</title>', false);
    }

    public function test_admin_sidebar_shows_pending_action_badges(): void
    {
        Ticket::query()->create([
            'user_id' => $this->client->id, 'subject' => 'Help A',
            'department' => 'technical', 'priority' => 'medium', 'status' => 'open',
        ]);
        Ticket::query()->create([
            'user_id' => $this->client->id, 'subject' => 'Help B',
            'department' => 'billing', 'priority' => 'low', 'status' => 'client-reply',
        ]);

        $service = Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => Product::query()->first()->id,
            'cycle' => 'monthly', 'status' => Service::STATUS_PENDING,
            'server_type' => 'none', 'expires_at' => now()->addMonth(),
        ]);

        CancellationRequest::query()->create([
            'service_id' => $service->id, 'user_id' => $this->client->id,
            'reason' => 'other', 'status' => 'pending',
        ]);

        app(BillingService::class)->createInvoice($this->client, [
            'type' => Invoice::TYPE_ORDER,
            'subtotal' => 10, 'setup_fee' => 0, 'discount' => 0, 'tax' => 0, 'total' => 10,
            'currency' => 'USD', 'due_date' => now()->addDay(),
            'gateway' => 'manual',
            'meta' => ['manual_claim' => ['reference' => 'QA-BADGE']],
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('<span class="nav-badge">2</span>', false)
            ->assertSee('<span class="nav-badge">1</span>', false);
    }

    public function test_panel_ajax_endpoints_fail_cleanly_without_panel(): void
    {
        $this->actingAs($this->admin);

        $this->getJson(route('admin.products.allocations', ['node_id' => 2]))->assertStatus(422);
        $this->getJson(route('admin.products.eggs', ['nest_id' => 1]))->assertStatus(422);
    }
}
