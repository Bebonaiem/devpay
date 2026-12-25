<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CheckoutFlowTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected User $admin;

    protected Product $basic;

    protected Product $pro;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'client'] as $role) {
            Role::findOrCreate($role);
        }

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com',
            'password' => 'password', 'balance' => 5000,
        ]);
        $this->client->assignRole('client');

        $this->admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole('admin');

        $this->basic = Product::query()->create([
            'slug' => 'basic', 'name' => ['ar' => 'ب', 'en' => 'Basic'],
            'server_type' => 'none', 'active' => true,
        ]);
        $this->basic->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        $this->pro = Product::query()->create([
            'slug' => 'pro', 'name' => ['ar' => 'ج', 'en' => 'Pro'],
            'server_type' => 'none', 'active' => true,
        ]);
        $this->pro->prices()->create(['cycle' => 'monthly', 'price' => 200]);
    }

    public function test_cart_to_wallet_checkout_provisions_service(): void
    {
        $this->actingAs($this->client);

        $this->post(route('cart.add', $this->basic), ['cycle' => 'monthly'])
            ->assertRedirect(route('cart.index'));

        $response = $this->post(route('checkout.store'), ['use_wallet' => true]);
        $invoiceId = Invoice::latest()->first()->id;
        $response->assertRedirect(route('invoices.show', $invoiceId));

        $this->assertEquals(Invoice::STATUS_PAID, Invoice::find($invoiceId)->status);
        $this->assertEquals(Service::STATUS_ACTIVE, $this->client->services()->first()->status);
        $this->assertEquals([], session('cart', []));
    }

    public function test_upgrade_flow_over_http(): void
    {
        $service = Service::query()->create([
            'user_id' => $this->client->id, 'product_id' => $this->basic->id,
            'cycle' => 'monthly', 'status' => Service::STATUS_ACTIVE,
            'server_type' => 'none', 'expires_at' => now()->addMonth(),
        ]);

        $this->actingAs($this->client);

        $this->get(route('services.upgrade', $service))->assertOk();

        $this->post(route('services.upgrade.store', $service), [
            'product_id' => $this->pro->id, 'use_wallet' => true,
        ])->assertRedirect(route('services.show', $service));

        $this->assertEquals($this->pro->id, $service->fresh()->product_id);
    }

    public function test_ticket_lifecycle_over_http(): void
    {
        $this->actingAs($this->client);

        $this->post(route('tickets.store'), [
            'subject' => 'Help', 'priority' => 'high', 'message' => 'My server is down',
        ])->assertRedirect();

        $ticket = Ticket::first();
        $this->assertEquals('open', $ticket->status);

        $this->actingAs($this->admin);
        $this->post(route('admin.tickets.reply', $ticket), ['message' => 'On it.'])
            ->assertRedirect();
        $this->assertEquals('answered', $ticket->fresh()->status);

        $this->post(route('admin.tickets.close', $ticket))->assertRedirect();
        $this->assertEquals('closed', $ticket->fresh()->status);
    }

    public function test_invoice_pdf_download(): void
    {
        $this->actingAs($this->client);

        $invoice = Invoice::query()->create([
            'user_id' => $this->client->id, 'type' => Invoice::TYPE_ORDER,
            'status' => Invoice::STATUS_PENDING, 'subtotal' => 100, 'total' => 100,
        ]);

        $response = $this->get(route('invoices.pdf', $invoice));
        $response->assertOk();
        $this->assertStringContainsString('pdf', $response->headers->get('Content-Type'));
    }

    public function test_locale_switch_and_status_page(): void
    {
        $response = $this->get('/?lang=ar');
        $response->assertOk();
        $this->assertStringContainsString('lang="ar"', $response->getContent());

        $this->get(route('status'))->assertOk();
    }

    public function test_api_tokens_listed_and_revoked(): void
    {
        $this->actingAs($this->client);

        $this->post(route('api-tokens.store'), ['name' => 'My bot'])->assertRedirect();

        $token = $this->client->tokens()->first();
        $this->assertEquals('My bot', $token->name);

        $this->get(route('wallet.cards'))->assertOk()->assertSee('My bot');

        $this->delete(route('wallet.tokens.destroy', $token->id))->assertRedirect();
        $this->assertEquals(0, $this->client->tokens()->count());

        // Cannot revoke someone else's token.
        $other = User::query()->create([
            'name' => 'Other', 'email' => 'other@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $otherToken = $other->createToken('x')->accessToken;

        $this->delete(route('wallet.tokens.destroy', $otherToken->id))->assertNotFound();
    }
}
