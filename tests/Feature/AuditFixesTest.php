<?php

namespace Tests\Feature;

use App\Jobs\DeliverChannelNotification;
use App\Mail\DevliopayMail;
use App\Models\Announcement;
use App\Models\ConfigOption;
use App\Models\Coupon;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\NotificationTemplate;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ServerInstance;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Services\BillingService;
use App\Services\NotificationService;
use App\Services\OutgoingWebhookService;
use App\Services\SocialLoginService;
use App\Services\WalletService;
use Gateways\PayPal\Gateway as PayPalGateway;
use Gateways\Stripe\Gateway as StripeGateway;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $user;

    protected User $other;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('admin');
        Role::findOrCreate('client');
        Role::findOrCreate('support');

        $this->admin = User::factory()->create(['email_verified_at' => now()]);
        $this->admin->assignRole('admin');

        $this->user = User::factory()->create(['email_verified_at' => now()]);
        $this->user->assignRole('client');

        $this->other = User::factory()->create(['email_verified_at' => now()]);
        $this->other->assignRole('client');
    }

    public function test_ticket_webhooks_do_not_leak_across_tenants(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $ownerEndpoint = WebhookEndpoint::query()->create([
            'user_id' => $this->user->id,
            'name' => 'Owner hook',
            'url' => 'https://example.com/owner',
            'secret' => 'wh_'.Str::random(32),
            'events' => ['ticket.created', 'ticket.reply', 'ticket.reopened'],
            'active' => true,
        ]);

        WebhookEndpoint::query()->create([
            'user_id' => $this->other->id,
            'name' => 'Other hook',
            'url' => 'https://example.com/other',
            'secret' => 'wh_'.Str::random(32),
            'events' => ['ticket.created', 'ticket.reply', 'ticket.reopened'],
            'active' => true,
        ]);

        $this->actingAs($this->user)->post(route('tickets.store'), [
            'subject' => 'Secret server issue',
            'priority' => 'high',
            'message' => 'Details',
        ])->assertRedirect();

        $ticket = Ticket::query()->firstOrFail();

        $this->actingAs($this->admin)->post(route('admin.tickets.reply', $ticket), [
            'message' => 'Working on it',
        ])->assertRedirect();

        $this->actingAs($this->user)->post(route('tickets.close', $ticket));
        $this->actingAs($this->user)->post(route('tickets.reopen', $ticket));

        Http::assertSent(fn ($req) => $req->url() === $ownerEndpoint->url);
        Http::assertNotSent(fn ($req) => $req->url() === 'https://example.com/other');
    }

    public function test_ticket_owner_cannot_download_internal_note_attachment(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('ticket-attachments/internal.txt', 'secret note');

        $ticket = Ticket::query()->create([
            'user_id' => $this->user->id,
            'subject' => 'Help',
            'priority' => 'medium',
        ]);

        $reply = $ticket->replies()->create([
            'user_id' => $this->admin->id,
            'message' => 'Internal staff note',
            'is_internal' => true,
        ]);

        $attachment = $reply->attachments()->create([
            'filename' => 'internal.txt',
            'path' => 'ticket-attachments/internal.txt',
            'mime_type' => 'text/plain',
            'size' => 11,
        ]);

        $this->actingAs($this->user)
            ->get(route('tickets.attachments.show', [$ticket, $attachment]))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('tickets.attachments.show', [$ticket, $attachment]))
            ->assertOk();
    }

    public function test_instance_configurable_does_not_fall_back_to_global_config(): void
    {
        Setting::set('gateway.stripe.restricted_key', 'rk_test_global_secret');
        Setting::flushCache();

        $gateway = new StripeGateway;
        $gateway->setInstanceConfig([], 99);

        $result = $gateway->testConnection();
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('No restricted key', $result['message']);
    }

    public function test_invoice_next_number_sorts_numerically_past_9999(): void
    {
        $year = now()->year;

        Invoice::query()->create([
            'user_id' => $this->user->id,
            'type' => Invoice::TYPE_WALLET,
            'status' => Invoice::STATUS_PENDING,
            'number' => "INV-{$year}-9999",
            'subtotal' => 10,
            'total' => 10,
            'currency' => 'USD',
        ]);

        $this->assertSame("INV-{$year}-10000", Invoice::nextNumber());

        Invoice::query()->create([
            'user_id' => $this->user->id,
            'type' => Invoice::TYPE_WALLET,
            'status' => Invoice::STATUS_PENDING,
            'number' => "INV-{$year}-10000",
            'subtotal' => 10,
            'total' => 10,
            'currency' => 'USD',
        ]);

        $this->assertSame("INV-{$year}-10001", Invoice::nextNumber());
    }

    public function test_currency_convert_to_base_uses_inactive_currency_rate(): void
    {
        Currency::query()->create([
            'code' => 'EGP',
            'name' => 'Egyptian Pound',
            'symbol' => 'E£',
            'rate' => 50,
            'active' => false,
            'is_default' => false,
        ]);
        Currency::clearCache();

        $this->assertEquals(10.0, Currency::convertToBase(500.0, 'EGP'));
    }

    public function test_config_option_number_treats_zero_max_as_unlimited_and_rejects_negative(): void
    {
        $option = ConfigOption::query()->create([
            'name' => ['en' => 'Extra Slots'],
            'type' => 'number',
            'values' => ['min' => 0, 'max' => 0, 'price_per_unit' => 2, 'setup_per_unit' => 0],
            'active' => true,
        ]);

        $priced = $option->priceFor(15);
        $this->assertEquals(30.0, $priced['price']);

        $this->expectException(HttpException::class);
        $option->priceFor(-3);
    }

    public function test_email_escapes_html_in_raw_lines_and_avoids_double_escaping_greeting(): void
    {
        Mail::fake();

        $recipient = User::factory()->create([
            'name' => "O'Brien & Co",
            'email_verified_at' => now(),
            'lang' => 'en',
        ]);

        $product = Product::query()->create([
            'slug' => 'xss-plan',
            'name' => ['en' => '<script>alert(1)</script>'],
            'server_type' => 'none',
            'active' => true,
        ]);

        app(NotificationService::class)->send('product.out_of_stock', $recipient, ['product' => $product]);

        Mail::assertQueued(DevliopayMail::class, function ($mail) {
            $html = $mail->render();

            return ! str_contains($html, '<script>alert(1)</script>')
                && str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;')
                && ! str_contains($html, '&amp;#039;');
        });
    }

    public function test_admin_checkboxes_can_be_unchecked_and_coupon_code_uppercased(): void
    {
        $template = NotificationTemplate::query()->updateOrCreate(
            ['event' => 'invoice.created'],
            [
                'name' => 'Invoice created',
                'mail_enabled' => true,
                'channels_enabled' => true,
                'active' => true,
            ]
        );

        $this->actingAs($this->admin)->put(route('admin.notifications.update', $template), [
            'subject' => 'Custom',
        ])->assertRedirect();

        $template->refresh();
        $this->assertFalse((bool) $template->mail_enabled);
        $this->assertFalse((bool) $template->channels_enabled);
        $this->assertFalse((bool) $template->active);

        $announcement = Announcement::query()->create([
            'title' => ['ar' => 'إعلان', 'en' => 'News'],
            'type' => 'info',
            'active' => true,
        ]);

        $this->actingAs($this->admin)->put(route('admin.announcements.update', $announcement), [
            'trans' => ['ar' => ['title' => 'إعلان']],
            'type' => 'info',
        ])->assertRedirect();

        $this->assertFalse((bool) $announcement->fresh()->active);

        $this->actingAs($this->admin)->post(route('admin.coupons.store'), [
            'code' => 'save20',
            'type' => 'percent',
            'value' => 20,
            'scope' => 'all',
            'active' => '1',
            'recurring' => '1',
        ])->assertRedirect();

        $coupon = Coupon::query()->where('code', 'SAVE20')->firstOrFail();
        $this->assertTrue((bool) $coupon->recurring);

        $this->actingAs($this->admin)->put(route('admin.coupons.update', $coupon), [
            'code' => 'save20',
            'type' => 'percent',
            'value' => 20,
            'scope' => 'all',
        ])->assertRedirect();

        $coupon->refresh();
        $this->assertFalse((bool) $coupon->active);
        $this->assertFalse((bool) $coupon->recurring);
    }

    public function test_telegram_token_is_not_serialized_in_job_and_discord_blocks_private_url(): void
    {
        Queue::fake();
        Setting::set('notify.telegram_bot_token', '123456:SECRET_TOKEN');
        Setting::set('notify.telegram_chat_id', '99999');
        Setting::set('notify.mail_enabled', '0');
        Setting::flushCache();

        app(NotificationService::class)->send('user.welcome', $this->user);

        Queue::assertPushed(DeliverChannelNotification::class, function ($job) {
            return $job->channel === 'telegram' && $job->secret === '';
        });

        $this->assertFalse(OutgoingWebhookService::isSafeUrl('http://127.0.0.1/hook'));
    }

    public function test_product_image_url_is_relative_and_shop_shows_matching_cycle_label(): void
    {
        $product = Product::query()->create([
            'slug' => 'daily-plan',
            'name' => ['ar' => 'يومي', 'en' => 'Daily Plan'],
            'image' => 'products/test.jpg',
            'server_type' => 'none',
            'active' => true,
        ]);

        ProductPrice::query()->create(['product_id' => $product->id, 'cycle' => 'daily', 'price' => 1.50]);
        ProductPrice::query()->create(['product_id' => $product->id, 'cycle' => 'monthly', 'price' => 20.00]);

        $this->assertSame('/storage/products/test.jpg', $product->imageUrl());

        $this->get(route('shop.index').'?lang=en')
            ->assertOk()
            ->assertSee('1.50')
            ->assertSee('Daily');
    }

    public function test_checkout_admin_settings_and_admin_products_have_no_nested_forms(): void
    {
        $product = Product::query()->create([
            'slug' => 'nest-check',
            'name' => ['ar' => 'اختبار', 'en' => 'Test Plan'],
            'server_type' => 'none',
            'active' => true,
        ]);
        ProductPrice::query()->create(['product_id' => $product->id, 'cycle' => 'monthly', 'price' => 10]);

        $this->actingAs($this->user)
            ->withSession(['cart' => [['product_id' => $product->id, 'cycle' => 'monthly', 'meta' => [], 'options' => []]]])
            ->get(route('checkout.index'))
            ->assertOk()
            ->tap(fn ($r) => $this->assertNoNestedForms($r->getContent()));

        $this->actingAs($this->admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->tap(fn ($r) => $this->assertNoNestedForms($r->getContent()));

        $this->actingAs($this->admin)
            ->get(route('admin.products.index'))
            ->assertOk()
            ->tap(fn ($r) => $this->assertNoNestedForms($r->getContent()));
    }

    public function test_api_reinstall_rejects_deleted_server_instance_instead_of_falling_back(): void
    {
        $product = Product::query()->create([
            'slug' => 'multi-inst',
            'name' => ['en' => 'Multi'],
            'server_type' => 'pterodactyl',
            'active' => true,
        ]);

        $instance = ServerInstance::query()->create([
            'extension' => 'pterodactyl',
            'name' => 'Node B',
            'enabled' => true,
            'settings' => ['url' => 'https://panel-b.example.com', 'key' => 'ptla_b'],
        ]);

        $service = Service::query()->create([
            'user_id' => $this->user->id,
            'product_id' => $product->id,
            'cycle' => 'monthly',
            'currency' => 'USD',
            'status' => Service::STATUS_ACTIVE,
            'server_type' => 'pterodactyl',
            'server_instance_id' => $instance->id,
            'ptero_server_id' => 42,
            'expires_at' => now()->addMonth(),
        ]);

        $instance->delete();

        $token = $this->user->createToken('bot', ['services:reinstall'])->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/v1/services/{$service->id}/reinstall")
            ->assertStatus(422);
    }

    public function test_webhooks_exclude_laravel_13_prevent_request_forgery_middleware(): void
    {
        $route = app('router')->getRoutes()->getByName('webhooks.handle');
        $this->assertNotNull($route);
        $this->assertContains(
            PreventRequestForgery::class,
            $route->excludedMiddleware()
        );
    }

    public function test_service_show_includes_initial_order_invoice_and_has_single_main_landmark(): void
    {
        $product = Product::query()->create([
            'slug' => 'inv-link-plan',
            'name' => ['en' => 'Link Plan'],
            'server_type' => 'none',
            'active' => true,
        ]);

        $order = $this->user->orders()->create([
            'status' => 'paid',
            'subtotal' => 10,
            'total' => 10,
            'currency' => 'USD',
        ]);

        $item = $order->items()->create([
            'product_id' => $product->id,
            'cycle' => 'monthly',
            'price' => 10,
            'setup_fee' => 0,
        ]);

        $orderInvoice = Invoice::query()->create([
            'user_id' => $this->user->id,
            'order_id' => $order->id,
            'type' => Invoice::TYPE_ORDER,
            'status' => Invoice::STATUS_PAID,
            'number' => 'INV-2026-7777',
            'subtotal' => 10,
            'total' => 10,
            'currency' => 'USD',
            'paid_at' => now(),
        ]);

        $service = Service::query()->create([
            'user_id' => $this->user->id,
            'product_id' => $product->id,
            'order_item_id' => $item->id,
            'cycle' => 'monthly',
            'currency' => 'USD',
            'status' => Service::STATUS_ACTIVE,
            'server_type' => 'none',
            'expires_at' => now()->addMonth(),
        ]);

        $response = $this->actingAs($this->user)
            ->get(route('services.show', $service))
            ->assertOk()
            ->assertSee($orderInvoice->displayNumber());

        $this->assertSame(1, substr_count(strtolower($response->getContent()), '<main'));
    }

    public function test_verification_and_social_login_enforce_two_factor_and_refuse_provider_relink(): void
    {
        $twoFaUser = User::factory()->create([
            'email' => 'tfa@example.com',
            'email_verified_at' => null,
            'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_confirmed_at' => now(),
            'provider' => 'google',
            'provider_id' => 'g-123',
        ]);
        $twoFaUser->assignRole('client');
        $code = $twoFaUser->issueVerificationCode();

        $this->post(route('verification.verify'), [
            'email' => $twoFaUser->email,
            'code' => $code,
        ])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->assertSame($twoFaUser->id, session('2fa:user_id'));

        $result = app(SocialLoginService::class)->resolveUser('discord', [
            'id' => 'd-999',
            'email' => 'tfa@example.com',
            'name' => 'Attacker',
            'avatar' => null,
            'email_verified' => true,
        ]);

        $this->assertSame('conflict', $result['status']);
        $this->assertNull($result['user']);
        $this->assertSame('google', $twoFaUser->fresh()->provider);
    }

    public function test_stripe_unpaid_checkout_webhook_and_paypal_incomplete_capture_are_ignored(): void
    {
        $invoice = Invoice::query()->create([
            'user_id' => $this->user->id,
            'type' => Invoice::TYPE_WALLET,
            'status' => Invoice::STATUS_PENDING,
            'number' => 'INV-2026-8801',
            'subtotal' => 25,
            'total' => 25,
            'currency' => 'USD',
        ]);

        $stripe = new StripeGateway;
        $event = (object) [
            'type' => 'checkout.session.completed',
            'data' => (object) [
                'object' => (object) [
                    'id' => 'cs_test_unpaid',
                    'payment_status' => 'unpaid',
                    'amount_total' => 2500,
                    'currency' => 'usd',
                    'metadata' => (object) ['invoice_id' => (string) $invoice->id],
                ],
            ],
        ];

        $stripe->handleEvent($event);
        $this->assertSame(Invoice::STATUS_PENDING, $invoice->fresh()->status);

        Setting::set('gateway.paypal.client_id', 'pp_id');
        Setting::set('gateway.paypal.client_secret', 'pp_secret');
        Setting::set('gateway.paypal.mode', 'sandbox');
        Setting::flushCache();

        Http::fake([
            '*/v1/oauth2/token' => Http::response(['access_token' => 'tok_123', 'expires_in' => 3600], 200),
            '*/v2/checkout/orders/ORD-1/capture' => Http::response([
                'id' => 'ORD-1',
                'purchase_units' => [[
                    'reference_id' => (string) $invoice->id,
                    'payments' => ['captures' => [[
                        'id' => 'CAP-1',
                        'status' => 'PENDING',
                        'custom_id' => (string) $invoice->id,
                        'amount' => ['value' => '25.00', 'currency_code' => 'USD'],
                    ]]],
                ]],
            ], 200),
        ]);

        (new PayPalGateway)->captureOrder('ORD-1');
        $this->assertSame(Invoice::STATUS_PENDING, $invoice->fresh()->status);
    }

    public function test_renewal_does_not_increment_coupon_used_and_refund_restores_wallet_paid(): void
    {
        $coupon = Coupon::query()->create([
            'code' => 'RENEW10',
            'type' => 'percent',
            'value' => 10,
            'scope' => 'all',
            'max_uses' => 5,
            'used' => 1,
            'recurring' => true,
            'active' => true,
        ]);

        $product = Product::query()->create([
            'slug' => 'ren-plan',
            'name' => ['en' => 'Renewal Plan'],
            'server_type' => 'none',
            'active' => true,
        ]);

        $service = Service::query()->create([
            'user_id' => $this->user->id,
            'product_id' => $product->id,
            'coupon_id' => $coupon->id,
            'cycle' => 'monthly',
            'currency' => 'USD',
            'status' => Service::STATUS_ACTIVE,
            'server_type' => 'none',
            'expires_at' => now()->addMonth(),
        ]);

        $renewal = Invoice::query()->create([
            'user_id' => $this->user->id,
            'service_id' => $service->id,
            'coupon_id' => $coupon->id,
            'type' => Invoice::TYPE_RENEWAL,
            'status' => Invoice::STATUS_PENDING,
            'number' => 'INV-2026-8802',
            'subtotal' => 20,
            'discount' => 2,
            'total' => 12,
            'currency' => 'USD',
            'meta' => ['wallet_paid' => 6.0],
        ]);

        app(BillingService::class)->markInvoicePaid($renewal, 'stripe', 'pi_test_8802', []);
        $this->assertSame(1, (int) $coupon->fresh()->used);

        app(BillingService::class)->applyRefund($renewal->fresh());
        $this->assertSame(Invoice::STATUS_REFUNDED, $renewal->fresh()->status);
        $this->assertSame(1, (int) $coupon->fresh()->used);
        $this->assertEquals(6.0, app(WalletService::class)->balance($this->user->fresh(), 'USD'));
    }

    public function test_terminate_expired_skips_service_with_future_expiry(): void
    {
        $product = Product::query()->create([
            'slug' => 'term-guard',
            'name' => ['en' => 'Term Guard'],
            'server_type' => 'none',
            'active' => true,
        ]);

        $service = Service::query()->create([
            'user_id' => $this->user->id,
            'product_id' => $product->id,
            'cycle' => 'monthly',
            'currency' => 'USD',
            'status' => Service::STATUS_SUSPENDED,
            'server_type' => 'none',
            'suspended_at' => now()->subDays(30),
            'expires_at' => now()->addDays(10),
        ]);

        $this->artisan('billing:terminate-expired')->assertSuccessful();
        $this->assertSame(Service::STATUS_SUSPENDED, $service->fresh()->status);
    }

    public function test_admin_invoice_search_is_grouped_and_supports_refunded_filter(): void
    {
        $inv1 = Invoice::query()->create([
            'user_id' => $this->user->id,
            'type' => Invoice::TYPE_WALLET,
            'status' => Invoice::STATUS_REFUNDED,
            'number' => 'INV-2026-9901',
            'subtotal' => 15,
            'total' => 15,
            'currency' => 'USD',
            'gateway' => 'stripe',
        ]);

        Invoice::query()->create([
            'user_id' => $this->other->id,
            'type' => Invoice::TYPE_WALLET,
            'status' => Invoice::STATUS_PAID,
            'number' => 'INV-2026-9901-OTHER',
            'subtotal' => 15,
            'total' => 15,
            'currency' => 'USD',
            'gateway' => 'paypal',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.invoices.index', ['q' => 'INV-2026-9901', 'gateway' => 'stripe', 'status' => 'refunded']))
            ->assertOk()
            ->assertSee($inv1->number)
            ->assertDontSee('INV-2026-9901-OTHER');
    }

    public function test_admin_product_unchecks_flags_and_rejects_negative_price(): void
    {
        $product = Product::query()->create([
            'slug' => 'flag-plan',
            'name' => ['ar' => 'خطة', 'en' => 'Flag Plan'],
            'server_type' => 'none',
            'active' => true,
            'featured' => true,
        ]);

        $this->actingAs($this->admin)->put(route('admin.products.update', $product), [
            'trans' => ['ar' => ['name' => 'خطة']],
            'server_type' => 'none',
            'prices' => ['monthly' => -5],
        ])->assertSessionHasErrors('prices.monthly');

        $this->actingAs($this->admin)->put(route('admin.products.update', $product), [
            'trans' => ['ar' => ['name' => 'خطة']],
            'server_type' => 'none',
            'prices' => ['monthly' => 10],
        ])->assertRedirect();

        $product->refresh();
        $this->assertFalse((bool) $product->active);
        $this->assertFalse((bool) $product->featured);
    }

    public function test_admin_settings_links_social_login_inputs_to_settings_form(): void
    {
        $html = $this->actingAs($this->admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/id="set-google-client-id"[^>]*form="settings-form"/', $html);
        $this->assertMatchesRegularExpression('/id="set-discord-client-secret"[^>]*form="settings-form"/', $html);
    }

    public function test_api_user_does_not_expose_internal_billing_fields(): void
    {
        $token = $this->user->createToken('bot', ['services:read'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonMissing(['ptero_user_id' => $this->user->ptero_user_id])
            ->assertJsonStructure(['id', 'name', 'email']);
    }

    protected function assertNoNestedForms(string $html): void
    {
        $depth = 0;
        preg_match_all('/<\s*(\/)?\s*form\b[^>]*>/i', $html, $matches, PREG_SET_ORDER);

        foreach ($matches as $tag) {
            $isClosing = ($tag[1] ?? '') === '/';

            if ($isClosing) {
                $depth = max(0, $depth - 1);
            } else {
                $this->assertSame(0, $depth, 'Found nested <form> tag: '.$tag[0]);
                $depth++;
            }
        }
    }
}
