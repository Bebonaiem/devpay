<?php

namespace Tests\Feature;

use App\Models\ConfigOption;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Testimonial;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Services\BillingService;
use App\Services\OutgoingWebhookService;
use Gateways\Stripe\Gateway as StripeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecurityFixesTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected User $admin;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'client'] as $role) {
            Role::findOrCreate($role);
        }

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com',
            'password' => 'password', 'balance' => 40,
            'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');

        $this->admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com',
            'password' => 'password', 'email_verified_at' => now(),
        ]);
        $this->admin->assignRole('admin');

        $this->product = Product::query()->create([
            'slug' => 'basic-fix', 'name' => ['en' => 'Basic'],
            'server_type' => 'none', 'active' => true,
        ]);
        $this->product->prices()->create(['cycle' => 'monthly', 'price' => 100]);
    }

    public function test_outgoing_webhook_blocks_private_and_loopback_urls(): void
    {
        $this->actingAs($this->client);

        foreach ([
            'http://127.0.0.1:8000/admin',
            'http://localhost/internal',
            'http://169.254.169.254/latest/meta-data',
            'http://10.0.0.5/hook',
        ] as $unsafeUrl) {
            $this->post(route('developers.webhooks.store'), [
                'name' => 'Bad',
                'url' => $unsafeUrl,
                'events' => ['invoice.paid'],
            ])->assertSessionHasErrors('url');
        }

        $this->assertEquals(0, WebhookEndpoint::count());

        Http::fake();
        $endpoint = $this->client->webhookEndpoints()->create([
            'name' => 'Unsafe',
            'url' => 'http://127.0.0.1/hook',
            'secret' => 'sec',
            'events' => ['invoice.paid'],
            'active' => true,
        ]);

        app(OutgoingWebhookService::class)->deliverTo($endpoint, 'invoice.paid', ['invoice_id' => 1]);

        Http::assertNothingSent();
        $this->assertEquals('blocked', $endpoint->fresh()->last_status);
    }

    public function test_partial_wallet_payment_is_recorded_and_refunded_on_cancel(): void
    {
        Setting::set('gateway.manual.enabled', '1');
        Setting::set('gateway.manual.instructions', 'Send to 0100');
        Setting::set('gateway.manual.account_details', 'Vodafone Cash 0100');

        $this->actingAs($this->client);
        $this->post(route('cart.add', $this->product), ['cycle' => 'monthly']);
        $this->post(route('checkout.store'), [
            'use_wallet' => true,
            'gateway' => 'manual',
        ])->assertRedirect();

        $invoice = Invoice::query()->latest('id')->firstOrFail();

        $this->assertEquals(60.00, (float) $invoice->total);
        $this->assertEquals(40.00, (float) ($invoice->meta['wallet_paid'] ?? 0));
        $this->assertEquals(0.00, (float) $this->client->fresh()->balance);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'gateway' => 'wallet',
            'amount' => 40,
            'status' => 'succeeded',
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.invoices.cancel', $invoice))
            ->assertRedirect();

        $this->assertEquals(Invoice::STATUS_CANCELLED, $invoice->fresh()->status);
        $this->assertEquals(40.00, (float) $this->client->fresh()->balance);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'gateway' => 'wallet',
            'status' => 'refunded',
        ]);
    }

    public function test_paypal_return_token_verifies_and_pays_invoice(): void
    {
        Setting::set('gateway.paypal.enabled', '1');
        Setting::set('gateway.paypal.client_id', 'pp_id');
        Setting::set('gateway.paypal.client_secret', 'pp_secret');
        Setting::set('gateway.paypal.mode', 'sandbox');

        $order = app(BillingService::class)->createOrder($this->client, [
            ['product_id' => $this->product->id, 'cycle' => 'monthly'],
        ]);
        $invoice = $order->invoices()->latest()->firstOrFail();
        $invoice->update(['gateway' => 'paypal', 'gateway_ref' => 'ORDER123']);

        Http::fake([
            'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'tok_123'], 200),
            'api-m.sandbox.paypal.com/v2/checkout/orders/ORDER123' => Http::response([
                'id' => 'ORDER123',
                'status' => 'APPROVED',
                'purchase_units' => [[
                    'reference_id' => (string) $invoice->id,
                    'custom_id' => (string) $invoice->id,
                ]],
            ], 200),
            'api-m.sandbox.paypal.com/v2/checkout/orders/ORDER123/capture' => Http::response([
                'id' => 'ORDER123',
                'status' => 'COMPLETED',
                'purchase_units' => [[
                    'reference_id' => (string) $invoice->id,
                    'payments' => [
                        'captures' => [[
                            'id' => 'CAP123',
                            'custom_id' => (string) $invoice->id,
                            'amount' => ['value' => '100.00', 'currency_code' => 'USD'],
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $this->actingAs($this->client)
            ->get(route('checkout.success', ['invoice' => $invoice->id, 'token' => 'ORDER123']))
            ->assertOk();

        $this->assertEquals(Invoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertEquals('CAP123', $invoice->fresh()->gateway_ref);
    }

    public function test_stripe_payment_failed_webhook_is_idempotent(): void
    {
        $order = app(BillingService::class)->createOrder($this->client, [
            ['product_id' => $this->product->id, 'cycle' => 'monthly'],
        ]);
        $invoice = $order->invoices()->latest()->firstOrFail();

        $event = (object) [
            'type' => 'payment_intent.payment_failed',
            'data' => (object) ['object' => (object) [
                'id' => 'pi_fail_1',
                'metadata' => ['invoice_id' => (string) $invoice->id],
                'last_payment_error' => (object) ['message' => 'Insufficient funds', 'code' => 'card_declined'],
            ]],
        ];

        $gateway = new StripeGateway;
        $gateway->handleEvent($event);
        $gateway->handleEvent($event);

        $this->assertEquals(1, Payment::query()->where('txn_id', 'pi_fail_1')->count());
    }

    public function test_admin_can_create_product_with_blank_setup_fee_and_sort(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.products.store'), [
                'trans' => ['ar' => ['name' => 'خطة تجريبية', 'description' => 'وصف'], 'en' => ['name' => 'Test Plan', 'description' => 'Desc']],
                'server_type' => 'none',
                'setup_fee' => null,
                'sort' => null,
                'active' => '1',
                'prices' => ['monthly' => 15],
            ])
            ->assertRedirect(route('admin.products.index'));

        $this->assertDatabaseHas('products', [
            'setup_fee' => 0,
            'sort' => 0,
        ]);
    }

    public function test_sitemap_renders_valid_unescaped_xml(): void
    {
        $response = $this->get(route('sitemap'));
        $response->assertOk();
        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', ltrim($response->getContent()));
        $this->assertStringContainsString('<urlset', $response->getContent());
    }

    public function test_shop_product_page_renders_with_attached_config_options(): void
    {
        $option = ConfigOption::query()->create([
            'name' => ['en' => 'Extra RAM', 'ar' => 'رام إضافي'],
            'description' => ['en' => 'Add more memory', 'ar' => 'إضافة ذاكرة'],
            'type' => 'select',
            'values' => [
                ['key' => 'ram_2gb', 'label' => '+2GB', 'price' => 5, 'setup' => 0],
            ],
            'required' => false,
            'active' => true,
            'sort' => 0,
        ]);
        $option->products()->attach($this->product->id);

        $this->get(route('shop.show', $this->product->slug))
            ->assertOk()
            ->assertSee('Extra RAM')
            ->assertSee('Add more memory')
            ->assertSee('+2GB');
    }

    public function test_api_user_hides_two_factor_and_verification_secrets(): void
    {
        $this->client->forceFill([
            'two_factor_secret' => 'SECRET123',
            'two_factor_recovery_codes' => ['CODE1'],
            'email_code' => '123456',
        ])->save();

        $token = $this->client->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonMissingPath('two_factor_secret')
            ->assertJsonMissingPath('two_factor_recovery_codes')
            ->assertJsonMissingPath('email_code');
    }

    public function test_admin_can_upload_testimonial_avatar_image(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->image('host.jpg', 200, 200);

        $this->actingAs($this->admin)
            ->post(route('admin.testimonials.store'), [
                'name' => 'Samir',
                'rating' => 5,
                'avatar_file' => $file,
                'trans' => ['ar' => ['text' => 'ممتاز'], 'en' => ['text' => 'Great!']],
                'active' => '1',
            ])
            ->assertRedirect(route('admin.testimonials.index'));

        $testimonial = Testimonial::query()->where('name', 'Samir')->firstOrFail();
        $this->assertStringStartsWith('testimonials/', (string) $testimonial->avatar);
        Storage::disk('public')->assertExists((string) $testimonial->avatar);

        $this->get(route('home'))->assertOk()->assertSee($testimonial->avatarUrl());

        $this->actingAs($this->admin)
            ->delete(route('admin.testimonials.destroy', $testimonial))
            ->assertRedirect(route('admin.testimonials.index'));

        Storage::disk('public')->assertMissing((string) $testimonial->avatar);
    }

    public function test_outgoing_webhooks_are_isolated_per_user(): void
    {
        Http::fake();

        $other = User::query()->create([
            'name' => 'Other', 'email' => 'other-wh@test.com',
            'password' => 'password', 'email_verified_at' => now(),
        ]);

        $this->client->webhookEndpoints()->create([
            'name' => 'Client Hook', 'url' => 'https://example.com/client-hook',
            'secret' => 'sec1', 'events' => ['invoice.paid'], 'active' => true,
        ]);
        $other->webhookEndpoints()->create([
            'name' => 'Other Hook', 'url' => 'https://example.com/other-hook',
            'secret' => 'sec2', 'events' => ['invoice.paid'], 'active' => true,
        ]);

        $billing = app(BillingService::class);
        $order = $billing->createOrder($this->client, [
            ['product_id' => $this->product->id, 'cycle' => 'monthly'],
        ]);
        $billing->markInvoicePaid($order->invoices()->latest()->firstOrFail(), 'manual', 'm-iso-1', []);

        Http::assertSent(fn ($r) => $r->url() === 'https://example.com/client-hook');
        Http::assertNotSent(fn ($r) => $r->url() === 'https://example.com/other-hook');
    }

    public function test_profile_and_orders_and_realtime_cart_persistence(): void
    {
        $this->actingAs($this->client);

        $this->get(route('profile.index'))->assertOk();
        $this->put(route('profile.update'), [
            'first_name' => 'Updated',
            'last_name' => 'Name',
            'country' => 'EG',
            'lang' => 'en',
        ])->assertRedirect();

        $this->assertEquals('Updated Name', $this->client->fresh()->name);

        $this->put(route('profile.password'), [
            'current_password' => 'wrong-pass',
            'password' => 'NewPass123!',
            'password_confirmation' => 'NewPass123!',
        ])->assertSessionHasErrors('current_password');

        $this->put(route('profile.password'), [
            'current_password' => 'password',
            'password' => 'NewPass123!',
            'password_confirmation' => 'NewPass123!',
        ])->assertRedirect();

        $this->post(route('cart.add', $this->product), ['cycle' => 'monthly'])->assertRedirect(route('cart.index'));
        $this->assertDatabaseHas('carts', ['user_id' => $this->client->id]);

        $order = app(BillingService::class)->createOrder($this->client, [
            ['product_id' => $this->product->id, 'cycle' => 'monthly'],
        ]);

        $this->get(route('orders.index'))->assertOk()->assertSee('#'.$order->id);
        $this->get(route('orders.show', $order))->assertOk();

        $other = User::query()->create([
            'name' => 'Other2', 'email' => 'other2@test.com',
            'password' => 'password', 'email_verified_at' => now(),
        ]);
        $other->assignRole('client');
        $this->actingAs($other)->get(route('orders.show', $order))->assertForbidden();

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Revenue (last 6 months)');
    }
}
