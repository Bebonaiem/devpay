<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Services\BillingService;
use App\Services\GatewayManager;
use App\Services\ProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class IntegrationsTest extends TestCase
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

    protected function makeProduct(): Product
    {
        $product = Product::query()->create([
            'slug' => 'basic-'.uniqid(), 'name' => ['en' => 'Basic'],
            'server_type' => 'none', 'active' => true,
        ]);
        $product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        return $product;
    }

    public function test_reports_page_and_csv_exports(): void
    {
        $billing = app(BillingService::class);
        $order = $billing->createOrder($this->client, [
            ['product_id' => $this->makeProduct()->id, 'cycle' => 'monthly'],
        ]);
        $billing->payWithWallet($this->client->fresh(), $order->invoices()->latest()->firstOrFail());

        $this->actingAs($this->admin)->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Revenue', false);

        foreach (['invoices', 'orders', 'services', 'users', 'payments', 'products'] as $type) {
            $response = $this->actingAs($this->admin)->get(route('admin.reports.export', $type));
            $response->assertOk();
            $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        }

        $this->actingAs($this->admin)->get(route('admin.reports.export', 'nope'))->assertNotFound();
    }

    public function test_products_csv_export_contains_product_rows(): void
    {
        $product = $this->makeProduct();

        $response = $this->actingAs($this->admin)->get(route('admin.reports.export', 'products'));
        $response->assertOk();

        $csv = $response->streamedContent();
        $this->assertStringContainsString('slug', $csv);
        $this->assertStringContainsString($product->slug, $csv);
    }

    public function test_manual_gateway_flow(): void
    {
        $manager = app(GatewayManager::class);
        $this->assertContains('manual', $manager->all()->pluck('slug'));

        Setting::set('gateway.manual.enabled', '1');
        Setting::set('gateway.manual.instructions', 'Send to 0100');
        Setting::set('gateway.manual.account_details', 'Vodafone Cash 0100');

        $billing = app(BillingService::class);
        $order = $billing->createOrder($this->client, [
            ['product_id' => $this->makeProduct()->id, 'cycle' => 'monthly'],
        ]);
        $invoice = $order->invoices()->latest()->firstOrFail();

        $url = $manager->find('manual')->pay($invoice);
        $this->assertStringContainsString(route('invoices.show', $invoice, false), $url);
        $this->assertEquals('manual', $invoice->fresh()->gateway);

        // Client sees the instructions on the invoice page.
        $html = $this->actingAs($this->client)->get(route('invoices.show', $invoice))->assertOk()->getContent();
        $this->assertStringContainsString('Send to 0100', $html);

        // Staff approves → paid + provisioned.
        app(BillingService::class)->markInvoicePaid($invoice->fresh(), 'manual', 'manual-1', []);
        $this->assertEquals(Invoice::STATUS_PAID, $invoice->fresh()->status);
    }

    public function test_panel_open_button_and_sync(): void
    {
        Setting::set('server.pterodactyl.url', 'https://panel.test');
        Setting::set('server.pterodactyl.key', 'ptla_fake');
        Setting::set('server.pterodactyl.enabled', '1');

        Http::fake(function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if (str_ends_with($path, '/servers/42')) {
                return Http::response(['data' => ['attributes' => [
                    'id' => 42, 'identifier' => 'abc', 'name' => 'Srv', 'suspended' => true,
                ]]], 200);
            }

            return Http::response(['data' => []], 200);
        });

        $service = Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $this->makeProduct()->id,
            'cycle' => 'monthly', 'status' => Service::STATUS_ACTIVE,
            'server_type' => 'pterodactyl', 'ptero_server_id' => 42,
            'expires_at' => now()->addMonth(),
        ]);

        // Open-panel button renders with the configured URL.
        $html = $this->actingAs($this->client)->get(route('services.show', $service))->assertOk()->getContent();
        $this->assertStringContainsString('https://panel.test', $html);

        // Sync pulls panel state into properties.
        $this->assertTrue(app(ProvisioningService::class)->syncFromPanel($service));
        $panel = $service->fresh()->properties['panel'];
        $this->assertTrue($panel['suspended']);
        $this->assertEquals('abc', $panel['identifier']);

        // Admin sync button + scheduled command.
        $this->actingAs($this->admin)->post(route('admin.services.sync', $service))->assertRedirect();
        $this->artisan('billing:sync-panel')->assertSuccessful();
    }

    public function test_outgoing_webhooks_deliver_signed(): void
    {
        Http::fake();

        $this->client->webhookEndpoints()->create([
            'name' => 'Bridge', 'url' => 'https://example.com/hook',
            'secret' => 's3cret', 'events' => ['invoice.paid'], 'active' => true,
        ]);

        $billing = app(BillingService::class);
        $order = $billing->createOrder($this->client, [
            ['product_id' => $this->makeProduct()->id, 'cycle' => 'monthly'],
        ]);
        $billing->markInvoicePaid($order->invoices()->latest()->firstOrFail(), 'manual', 'm-1', []);

        Http::assertSent(function ($request) {
            if ($request->url() !== 'https://example.com/hook') {
                return false;
            }

            $sig = $request->header('X-Devliopay-Signature')[0] ?? null;
            $expected = hash_hmac('sha256', $request->body(), 's3cret');

            return hash_equals($expected, (string) $sig)
                && str_contains($request->body(), 'invoice.paid');
        });

        $this->assertEquals('ok', WebhookEndpoint::first()->fresh()->last_status);
    }

    public function test_developers_crud(): void
    {
        $this->actingAs($this->client);

        $this->get(route('developers.index'))->assertOk()->assertSee('Outgoing webhooks', false);

        $this->post(route('developers.webhooks.store'), [
            'name' => 'Bridge', 'url' => 'https://example.com/hook', 'events' => ['invoice.paid'],
        ])->assertRedirect()->assertSessionHas('endpoint_secret');

        $ep = WebhookEndpoint::first();

        $this->post(route('developers.webhooks.toggle', $ep))->assertRedirect();
        $this->assertFalse($ep->fresh()->active);

        // Cannot touch someone else's endpoint.
        $other = User::query()->create([
            'name' => 'Other', 'email' => 'other@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $other->assignRole('client');

        $this->actingAs($other);
        $this->post(route('developers.webhooks.toggle', $ep))->assertForbidden();
        $this->delete(route('developers.webhooks.destroy', $ep))->assertForbidden();

        $this->actingAs($this->client);
        $this->delete(route('developers.webhooks.destroy', $ep))->assertRedirect();
        $this->assertEquals(0, WebhookEndpoint::count());
    }

    public function test_client_can_close_own_ticket(): void
    {
        $ticket = $this->client->tickets()->create([
            'subject' => 'Server issue',
            'priority' => 'high',
            'status' => 'open',
        ]);

        $other = User::query()->create([
            'name' => 'Other Client',
            'email' => 'other_client@test.com',
            'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $other->assignRole('client');

        $this->actingAs($other);
        $this->post(route('tickets.close', $ticket))->assertForbidden();

        $this->actingAs($this->client);
        $this->post(route('tickets.close', $ticket))->assertRedirect();
        $this->assertEquals('closed', $ticket->fresh()->status);
    }

    public function test_service_shows_connection_address_and_panel_info(): void
    {
        $service = Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $this->makeProduct()->id,
            'cycle' => 'monthly',
            'status' => Service::STATUS_ACTIVE,
            'server_type' => 'pterodactyl',
            'properties' => [
                'server_name' => 'survival-world-01',
                'connection' => 'play.myserver.com:25565',
                'memory' => 4096,
                'cpu' => 200,
                'disk' => 10240,
            ],
            'expires_at' => now()->addMonth(),
        ]);

        $html = $this->actingAs($this->client)->get(route('services.show', $service))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('play.myserver.com:25565', $html);
        $this->assertStringContainsString('survival-world-01', $html);
    }

    public function test_invoice_pdf_downloads_cleanly(): void
    {
        $billing = app(BillingService::class);
        $order = $billing->createOrder($this->client, [
            ['product_id' => $this->makeProduct()->id, 'cycle' => 'monthly'],
        ]);
        $invoice = $order->invoices()->latest()->firstOrFail();

        $response = $this->actingAs($this->client)->get(route('invoices.pdf', $invoice));
        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_staff_can_download_any_invoice_pdf_but_other_clients_cannot(): void
    {
        $billing = app(BillingService::class);
        $order = $billing->createOrder($this->client, [
            ['product_id' => $this->makeProduct()->id, 'cycle' => 'monthly'],
        ]);
        $invoice = $order->invoices()->latest()->firstOrFail();

        $this->actingAs($this->admin)
            ->get(route('invoices.pdf', $invoice))
            ->assertOk();

        $other = User::query()->create([
            'name' => 'Other', 'email' => 'other@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $other->assignRole('client');

        $this->actingAs($other)
            ->get(route('invoices.pdf', $invoice))
            ->assertForbidden();
    }

    public function test_client_can_trigger_power_actions_on_active_server(): void
    {
        Setting::set('server.pterodactyl.url', 'https://panel.example.com');
        Setting::set('server.pterodactyl.key', 'ptla_testkey');
        Setting::set('server.pterodactyl.client_key', 'ptlc_testclientkey');

        Http::fake([
            'https://panel.example.com/api/client/servers/abc-123/power' => Http::response([], 204),
        ]);

        $service = Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $this->makeProduct()->id,
            'cycle' => 'monthly',
            'status' => Service::STATUS_ACTIVE,
            'server_type' => 'pterodactyl',
            'ptero_server_id' => 99,
            'properties' => [
                'ptero_identifier' => 'abc-123',
            ],
            'expires_at' => now()->addMonth(),
        ]);

        // Power action by owner works
        $this->actingAs($this->client)
            ->post(route('services.power', $service), ['signal' => 'restart'])
            ->assertRedirect()
            ->assertSessionHas('status');

        Http::assertSent(fn ($req) => str_contains($req->url(), '/api/client/servers/abc-123/power')
            && $req['signal'] === 'restart');

        // Other client cannot control this server
        $other = User::query()->create([
            'name' => 'Stranger', 'email' => 'stranger@test.com', 'password' => 'password',
        ]);
        $other->assignRole('client');

        $this->actingAs($other)
            ->post(route('services.power', $service), ['signal' => 'stop'])
            ->assertForbidden();

        // Inactive service rejects power action
        $service->update(['status' => Service::STATUS_SUSPENDED]);
        $this->actingAs($this->client)
            ->post(route('services.power', $service), ['signal' => 'start'])
            ->assertStatus(422);
    }
}
