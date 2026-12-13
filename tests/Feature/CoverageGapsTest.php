<?php

namespace Tests\Feature;

use App\Models\ConfigOption;
use App\Models\CustomProperty;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Service;
use App\Models\Setting;
use App\Models\TaxRule;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\BillingService;
use App\Services\NotificationService;
use App\Services\ProvisioningService;
use App\Services\WalletService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CoverageGapsTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected Product $product;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');
        Role::findOrCreate('admin');
        Role::findOrCreate('support');
        Role::findOrCreate('accountant');

        $this->client = $this->makeUser('client@test.com', 500);
        $this->admin = $this->makeUser('admin@test.com');
        $this->admin->assignRole('admin');

        $this->product = Product::query()->create([
            'slug' => 'plan', 'name' => ['en' => 'Plan', 'ar' => 'باقة'],
            'server_type' => 'none', 'setup_fee' => 0, 'active' => true,
        ]);
        $this->product->prices()->create(['cycle' => 'monthly', 'price' => 100]);
    }

    protected function makeUser(string $email, float $balance = 0, string $role = 'client'): User
    {
        $user = User::query()->create([
            'name' => 'User '.uniqid(), 'email' => $email, 'password' => 'password',
            'balance' => $balance, 'country' => 'US', 'email_verified_at' => now(),
        ]);
        $user->assignRole($role);

        return $user;
    }

    protected function makeInvoice(User $user): Invoice
    {
        $order = app(BillingService::class)->createOrder($user, [
            ['product_id' => $this->product->id, 'cycle' => 'monthly'],
        ]);

        return $order->invoices()->latest()->firstOrFail();
    }

    public function test_password_reset_full_flow_and_token_revocation(): void
    {
        Notification::fake();

        $plainToken = $this->client->createToken('bot', ['invoices:read'])->plainTextToken;
        $this->assertNotEmpty($plainToken);

        $this->post(route('password.email'), ['email' => $this->client->email])->assertRedirect();

        $resetToken = null;
        Notification::assertSentTo($this->client, ResetPassword::class, function ($notification) use (&$resetToken) {
            $resetToken = $notification->token;

            return true;
        });
        $this->assertNotEmpty($resetToken);
        $this->assertEquals(1, $this->client->tokens()->count());

        $this->post(route('password.update'), [
            'token' => $resetToken,
            'email' => $this->client->email,
            'password' => 'brand-new-secret',
            'password_confirmation' => 'brand-new-secret',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Auth::attempt(['email' => $this->client->email, 'password' => 'brand-new-secret']));
        $this->assertEquals(0, $this->client->fresh()->tokens()->count());
    }

    public function test_turnstile_success_allows_registration(): void
    {
        Setting::set('site.turnstile_site_key', 'key_x');
        Setting::set('site.turnstile_secret', 'secret_x');

        Http::fake(fn () => Http::response(['success' => true], 200));

        $this->post(route('register'), [
            'first_name' => 'Turn',
            'last_name' => 'Stile',
            'email' => 'turnstile@test.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'country' => 'EG',
            'cf-turnstile-response' => 'token_123',
        ])->assertRedirect(route('verification.notice', ['email' => 'turnstile@test.com']));

        $this->assertNotNull(User::where('email', 'turnstile@test.com')->first());
    }

    public function test_turnstile_network_failure_blocks_registration_gracefully(): void
    {
        Setting::set('site.turnstile_secret', 'secret_x');

        Http::fake(fn () => throw new ConnectionException('cURL error 60: SSL certificate problem'));

        $this->post(route('register'), [
            'first_name' => 'Turn',
            'last_name' => 'Stile',
            'email' => 'turnstile-down@test.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'cf-turnstile-response' => 'token_123',
        ])->assertSessionHasErrors('captcha');

        $this->assertNull(User::where('email', 'turnstile-down@test.com')->first());
    }

    public function test_empty_cart_checkout_redirects_to_cart_with_error(): void
    {
        $this->actingAs($this->client)
            ->get(route('checkout.index'))
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasErrors('cart');

        $this->actingAs($this->client)
            ->post(route('checkout.store'))
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasErrors('cart');
    }

    public function test_gateway_start_failure_shows_friendly_error_on_invoice(): void
    {
        Setting::set('gateway.paypal.enabled', '1');
        Setting::set('gateway.paypal.client_id', 'pp_id');
        Setting::set('gateway.paypal.client_secret', 'pp_secret');
        Setting::set('gateway.paypal.mode', 'sandbox');

        Http::fake(fn () => throw new ConnectionException('cURL error 6: Could not resolve host'));

        $invoice = $this->makeInvoice($this->client);

        $this->actingAs($this->client)
            ->post(route('invoices.pay', $invoice), ['gateway' => 'paypal'])
            ->assertRedirect(route('invoices.show', $invoice))
            ->assertSessionHasErrors('gateway');
    }

    public function test_api_resources_shape_and_abilities(): void
    {
        $invoice = $this->makeInvoice($this->client);
        $service = Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $this->product->id,
            'cycle' => 'monthly',
            'status' => Service::STATUS_ACTIVE,
            'server_type' => 'none',
            'properties' => ['connection' => '1.2.3.4:25565', 'nest_id' => 99, 'secret' => 'x'],
            'expires_at' => now()->addMonth(),
        ]);

        $readToken = $this->client->createToken('reader', ['invoices:read', 'services:read'])->plainTextToken;

        $list = $this->withHeader('Authorization', 'Bearer '.$readToken)
            ->getJson('/api/v1/invoices')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $first = $list->json('data.0');
        $this->assertEquals($invoice->id, $first['id']);
        $this->assertArrayHasKey('number', $first);
        $this->assertArrayHasKey('total', $first);
        $this->assertArrayNotHasKey('meta', $first);

        $svc = $this->withHeader('Authorization', 'Bearer '.$readToken)
            ->getJson('/api/v1/services/'.$service->id)
            ->assertOk();
        $this->assertEquals(['connection' => '1.2.3.4:25565'], $svc->json('data.connection'));

    }

    public function test_api_token_shown_by_ui_flow_authenticates(): void
    {
        $response = $this->actingAs($this->client)
            ->post(route('api-tokens.store'), [
                'name' => 'UI bot',
                'abilities' => ['invoices:read'],
                'expires' => 'never',
            ])
            ->assertRedirect();

        $plain = session('api_token');
        $this->assertNotEmpty($plain);
        $this->assertStringContainsString('|', $plain);

        // The exact string shown to the user must work as a Bearer token.
        $this->withHeader('Authorization', 'Bearer '.$plain)
            ->getJson('/api/v1/invoices')
            ->assertOk();
    }

    public function test_api_token_without_ability_is_forbidden(): void
    {
        // Separate test: Sanctum guard caches the authenticated token
        // across requests within one test, so a second token would leak.
        $writeOnly = $this->client->createToken('writer', ['services:reinstall'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$writeOnly)
            ->getJson('/api/v1/invoices')
            ->assertForbidden();
    }

    public function test_setting_legacy_plaintext_and_corrupt_payload_handling(): void
    {
        DB::table('settings')->insert(['key' => 'site.name', 'value' => 'Plain Legacy Name']);
        Setting::flushCache();
        $this->assertEquals('Plain Legacy Name', Setting::get('site.name', 'fallback'));

        $corrupt = base64_encode(json_encode(['iv' => 'abc', 'value' => 'xyz', 'mac' => 'def']));
        DB::table('settings')->where('key', 'site.name')->update(['value' => $corrupt]);
        Setting::flushCache();
        $this->assertEquals('fallback', Setting::get('site.name', 'fallback'));
    }

    public function test_invoice_number_is_not_reused_after_middle_delete(): void
    {
        $billing = app(BillingService::class);
        $make = fn () => $billing->createInvoice($this->client, [
            'type' => Invoice::TYPE_WALLET, 'subtotal' => 10, 'total' => 10,
            'due_date' => now()->addDay(),
        ]);

        $first = $make();
        $second = $make();
        $prefix = 'INV-'.now()->year.'-';
        $this->assertEquals($prefix.'0001', $first->number);
        $this->assertEquals($prefix.'0002', $second->number);

        $first->delete();

        $this->assertEquals($prefix.'0003', Invoice::nextNumber());
    }

    public function test_wallet_service_guards(): void
    {
        $wallet = app(WalletService::class);

        foreach ([0, -5] as $bad) {
            try {
                $wallet->credit($this->client, $bad, WalletTransaction::REASON_TOPUP);
                $this->fail('Expected 422 for credit '.$bad);
            } catch (HttpException $e) {
                $this->assertEquals(422, $e->getStatusCode());
            }
        }

        try {
            $wallet->debit($this->client->fresh(), 999999, WalletTransaction::REASON_PURCHASE);
            $this->fail('Expected 422 for overdraft debit.');
        } catch (HttpException $e) {
            $this->assertEquals(422, $e->getStatusCode());
        }

        $tx = $wallet->credit($this->client->fresh(), 25, WalletTransaction::REASON_TOPUP);
        $this->assertEquals(525.0, (float) $tx->balance_after);
    }

    public function test_admin_authorization_matrix(): void
    {
        $support = $this->makeUser('support@test.com', role: 'support');
        $accountant = $this->makeUser('accountant@test.com', role: 'accountant');

        $invoice = $this->makeInvoice($this->client);

        // Accountant can mark paid (finance group) …
        $this->actingAs($accountant)
            ->post(route('admin.invoices.mark-paid', $invoice))
            ->assertRedirect();
        $this->assertEquals(Invoice::STATUS_PAID, $invoice->fresh()->status);

        // … but cannot open gateway settings (admin-only group).
        $this->actingAs($accountant)->get(route('admin.gateways.index'))->assertForbidden();

        // Support cannot create coupons (admin-only) …
        $this->actingAs($support)
            ->post(route('admin.coupons.store'), ['code' => 'X1', 'type' => 'percent', 'value' => 5])
            ->assertForbidden();

        // … but can reply to tickets (support group).
        $ticket = Ticket::query()->create([
            'user_id' => $this->client->id, 'subject' => 'Help', 'priority' => 'low', 'status' => 'open',
        ]);
        $this->actingAs($support)
            ->post(route('admin.tickets.reply', $ticket), ['message' => 'On it.'])
            ->assertRedirect();
        $this->assertEquals('answered', $ticket->fresh()->status);
    }

    public function test_ticket_attachment_staff_access_and_ticket_mismatch(): void
    {
        Storage::fake('local');

        $ticket = Ticket::query()->create([
            'user_id' => $this->client->id, 'subject' => 'Files', 'priority' => 'low', 'status' => 'open',
        ]);
        $otherTicket = Ticket::query()->create([
            'user_id' => $this->client->id, 'subject' => 'Other', 'priority' => 'low', 'status' => 'open',
        ]);
        $reply = $ticket->replies()->create(['user_id' => $this->client->id, 'message' => 'file attached']);
        $attachment = $reply->attachments()->create([
            'path' => 'ticket-attachments/a.txt', 'filename' => 'a.txt',
            'filesize' => 3, 'mime_type' => 'text/plain',
        ]);
        Storage::disk('local')->put('ticket-attachments/a.txt', 'abc');

        $support = $this->makeUser('support2@test.com', role: 'support');
        $this->actingAs($support)
            ->get(route('tickets.attachments.show', [$ticket, $attachment]))
            ->assertOk();

        $this->actingAs($this->client)
            ->get(route('tickets.attachments.show', [$otherTicket, $attachment]))
            ->assertNotFound();
    }

    protected function fakePanel(int $suspendStatus = 204, int $unsuspendStatus = 204, int $createStatus = 201): void
    {
        Setting::set('server.pterodactyl.url', 'https://panel.test');
        Setting::set('server.pterodactyl.key', 'ptla_fake');
        Setting::set('server.pterodactyl.enabled', '1');

        Http::fake(function ($request) use ($suspendStatus, $unsuspendStatus, $createStatus) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $method = $request->method();

            if ($method === 'GET' && str_contains($path, '/users')) {
                return Http::response(['data' => []], 200);
            }
            if ($method === 'POST' && str_ends_with($path, '/users')) {
                return Http::response(['data' => ['attributes' => ['id' => 5, 'email' => 'client@test.com']]], 201);
            }
            if ($method === 'GET' && str_contains($path, '/allocations')) {
                return Http::response(['data' => [['attributes' => ['id' => 9, 'assigned' => false]]]], 200);
            }
            if ($method === 'GET' && str_contains($path, '/eggs')) {
                return Http::response(['data' => [['attributes' => ['id' => 3, 'name' => 'Paper']]]], 200);
            }
            if ($method === 'GET' && str_contains($path, '/nests')) {
                return Http::response(['data' => [['attributes' => ['id' => 1, 'name' => 'Minecraft']]]], 200);
            }
            if ($method === 'GET' && str_ends_with($path, '/nodes')) {
                return Http::response(['data' => [['attributes' => ['id' => 2, 'name' => 'Node 1', 'maintenance_mode' => false]]]], 200);
            }
            if ($method === 'POST' && str_ends_with($path, '/servers')) {
                return $createStatus === 201
                    ? Http::response(['data' => ['attributes' => ['id' => 42, 'identifier' => 'abc123']]], 201)
                    : Http::response(['errors' => [['detail' => 'panel boom']]], $createStatus);
            }
            if (str_contains($path, '/unsuspend')) {
                return Http::response(null, $unsuspendStatus);
            }
            if (str_contains($path, '/suspend')) {
                return Http::response(null, $suspendStatus);
            }
            if ($method === 'DELETE') {
                return Http::response(null, 204);
            }
            if ($method === 'PATCH') {
                return Http::response(['data' => ['attributes' => ['id' => 42]]], 200);
            }

            return Http::response(['data' => []], 200);
        });
    }

    protected function panelProduct(): Product
    {
        $product = Product::query()->create([
            'slug' => 'mc-panel', 'name' => ['en' => 'MC', 'ar' => 'ماين'],
            'server_type' => 'pterodactyl', 'setup_fee' => 0, 'active' => true,
            'settings' => ['nest_id' => 1, 'egg_id' => 3, 'node_id' => 2, 'memory' => 1024, 'cpu' => 100, 'disk' => 5120],
        ]);
        $product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        return $product;
    }

    public function test_panel_create_failure_keeps_service_pending(): void
    {
        $this->fakePanel(createStatus: 500);
        $product = $this->panelProduct();

        $service = Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $product->id,
            'cycle' => 'monthly',
            'status' => Service::STATUS_PENDING,
            'server_type' => 'pterodactyl',
            'properties' => $product->settings,
            'expires_at' => now()->addMonth(),
        ]);

        $this->assertFalse(app(ProvisioningService::class)->createServer($service));
        $this->assertEquals(Service::STATUS_PENDING, $service->fresh()->status);
        $this->assertNull($service->fresh()->ptero_server_id);
    }

    public function test_suspend_command_does_not_notify_on_panel_failure(): void
    {
        Mail::fake();
        $this->fakePanel(suspendStatus: 500);
        $product = $this->panelProduct();

        $service = Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $product->id,
            'cycle' => 'monthly',
            'status' => Service::STATUS_ACTIVE,
            'server_type' => 'pterodactyl',
            'ptero_server_id' => 42,
            'properties' => $product->settings,
            'expires_at' => now()->subDay(),
        ]);

        $exit = Artisan::call('billing:suspend-expired');

        $this->assertEquals(0, $exit);
        $this->assertStringContainsString('Suspended 0', Artisan::output());
        $this->assertEquals(Service::STATUS_ACTIVE, $service->fresh()->status);
        Mail::assertNothingSent();
    }

    public function test_renewal_unsuspend_failure_keeps_suspension_clock_fresh(): void
    {
        $this->fakePanel(unsuspendStatus: 500);
        $product = $this->panelProduct();

        $oldSuspendedAt = now()->subDays(3);
        $service = Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $product->id,
            'cycle' => 'monthly',
            'status' => Service::STATUS_SUSPENDED,
            'server_type' => 'pterodactyl',
            'ptero_server_id' => 42,
            'properties' => $product->settings,
            'expires_at' => now()->subDay(),
            'suspended_at' => $oldSuspendedAt,
        ]);

        $billing = app(BillingService::class);
        $invoice = $billing->createRenewalInvoice($service);
        $billing->markInvoicePaid($invoice->fresh(), 'manual', 'manual-renew-1', []);

        $fresh = $service->fresh();
        $this->assertEquals(Service::STATUS_SUSPENDED, $fresh->status);
        $this->assertTrue($fresh->expires_at->isFuture());
        $this->assertTrue($fresh->suspended_at->gt(now()->subDay()), 'suspended_at should be refreshed so the grace clock restarts');
    }

    public function test_user_name_parts_fall_back_to_combined_name(): void
    {
        // Legacy/seeded users carry only `name`; the accessors derive
        // the parts so the profile form prefills instead of showing
        // empty required fields.
        $legacy = new User(['name' => 'Mary Jane Watson']);
        $this->assertSame('Mary', $legacy->first_name);
        $this->assertSame('Jane Watson', $legacy->last_name);

        $single = new User(['name' => 'Admin']);
        $this->assertSame('Admin', $single->first_name);
        $this->assertSame('Admin', $single->last_name);

        // Stored parts always win over the derivation.
        $explicit = new User([
            'name' => 'Mary Jane Watson', 'first_name' => 'MJ', 'last_name' => 'Parker',
        ]);
        $this->assertSame('MJ', $explicit->first_name);
        $this->assertSame('Parker', $explicit->last_name);

        $legacy->forceFill(['email' => 'legacy@test.com', 'password' => 'legacy-pass-123'])->save();

        $this->actingAs($legacy)
            ->get(route('profile.index'))
            ->assertOk()
            ->assertSee('Mary', false);
    }

    public function test_theme_assets_get_cache_headers(): void
    {
        $versioned = $this->get(route('theme.asset', ['slug' => 'default', 'path' => 'css/app.css', 'v' => 123]))
            ->assertOk();
        // Symfony normalizes directive order in Cache-Control.
        $this->assertStringContainsString('immutable', $versioned->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=31536000', $versioned->headers->get('Cache-Control'));

        $plain = $this->get(route('theme.asset', ['slug' => 'default', 'path' => 'css/app.css']))
            ->assertOk();
        $this->assertStringContainsString('max-age=3600', $plain->headers->get('Cache-Control'));
    }

    public function test_backup_command_fails_gracefully_for_unreachable_mysql(): void
    {
        Storage::fake('local');
        config([
            'database.default' => 'mysqltest',
            'database.connections.mysqltest' => [
                'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1,
                'database' => 'nope', 'username' => 'root', 'password' => '',
            ],
        ]);

        $this->artisan('billing:backup')->assertExitCode(1);
        config(['database.default' => 'sqlite']);
        $this->assertEquals([], Storage::disk('local')->files('backups'));
    }

    public function test_checkout_success_with_bogus_session_stays_pending(): void
    {
        $invoice = $this->makeInvoice($this->client);

        // No Stripe restricted key configured in this test DB, so the
        // verification attempt fails gracefully and the invoice stays
        // pending with the waiting-for-confirmation page.
        $this->actingAs($this->client)
            ->get(route('checkout.success', ['invoice' => $invoice->id, 'session_id' => 'cs_bogus999999']))
            ->assertOk()
            ->assertSee('Waiting for confirmation');

        $this->assertEquals(Invoice::STATUS_PENDING, $invoice->fresh()->status);
    }

    public function test_quote_aborts_when_required_option_missing(): void
    {
        $option = ConfigOption::query()->create([
            'name' => ['en' => 'Req Slots', 'ar' => 'خانات'],
            'type' => 'select',
            'values' => [['key' => 'req10', 'label' => '10 slots', 'price' => 3, 'setup' => 0]],
            'required' => true,
            'active' => true,
        ]);
        $option->products()->attach($this->product->id);

        $billing = app(BillingService::class);

        try {
            $billing->quote([['product_id' => $this->product->id, 'cycle' => 'monthly']]);
            $this->fail('Expected 422 for missing required option.');
        } catch (HttpException $e) {
            $this->assertEquals(422, $e->getStatusCode());
        }

        $quote = $billing->quote([[
            'product_id' => $this->product->id, 'cycle' => 'monthly',
            'options' => [['option_id' => $option->id, 'value' => 'req10']],
        ]]);
        $this->assertEquals(103.0, $quote['subtotal']);
    }

    public function test_seeder_refuses_default_admin_password_in_production(): void
    {
        $this->app->instance('env', 'production');

        try {
            (new DatabaseSeeder)->run();
            $this->fail('Expected RuntimeException for default admin password in production.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('ADMIN_PASSWORD', $e->getMessage());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_ticket_upload_stores_attachment_on_private_disk(): void
    {
        Storage::fake('local');

        $response = $this->actingAs($this->client)
            ->post(route('tickets.store'), [
                'subject' => 'With proof',
                'priority' => 'medium',
                'department' => 'technical',
                'message' => 'See attached proof.',
                'attachments' => [UploadedFile::fake()->create('proof.pdf', 10, 'application/pdf')],
            ]);

        $ticket = Ticket::query()->where('subject', 'With proof')->firstOrFail();
        $response->assertRedirect(route('tickets.show', $ticket));

        $attachment = $ticket->replies()->first()->attachments()->firstOrFail();
        Storage::disk('local')->assertExists($attachment->path);
        $this->assertFileDoesNotExist(storage_path('app/public/'.$attachment->path));

        $this->actingAs($this->client)
            ->get(route('tickets.attachments.show', [$ticket, $attachment]))
            ->assertOk();
    }

    public function test_admin_invoice_search_matches_display_number(): void
    {
        $invoice = $this->makeInvoice($this->client);

        $this->actingAs($this->admin)
            ->get(route('admin.invoices.index', ['q' => $invoice->displayNumber()]))
            ->assertOk()
            ->assertSee($invoice->displayNumber());
    }

    public function test_paypal_gateway_test_button_path_is_graceful_without_credentials(): void
    {
        // No PayPal credentials stored: the generic test action must
        // fail gracefully (not 500) and the edit page must offer it.
        $this->actingAs($this->admin)
            ->get(route('admin.gateways.edit', 'paypal'))
            ->assertOk()
            ->assertSee('Test connection');

        $this->actingAs($this->admin)
            ->post(route('admin.gateways.test', 'paypal'))
            ->assertRedirect()
            ->assertSessionHas('gateway_error');
    }

    public function test_two_factor_secret_is_encrypted_at_rest(): void
    {
        $this->client->forceFill([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => ['code-one', 'code-two'],
        ])->save();

        $rawSecret = DB::table('users')->where('id', $this->client->id)->value('two_factor_secret');
        $rawCodes = DB::table('users')->where('id', $this->client->id)->value('two_factor_recovery_codes');

        $this->assertNotEquals('JBSWY3DPEHPK3PXP', $rawSecret);
        $this->assertStringNotContainsString('code-one', (string) $rawCodes);
        $this->assertEquals('JBSWY3DPEHPK3PXP', Crypt::decryptString($rawSecret));
        $this->assertEquals('JBSWY3DPEHPK3PXP', $this->client->fresh()->two_factor_secret);
        $this->assertEquals(['code-one', 'code-two'], $this->client->fresh()->two_factor_recovery_codes);
        $this->assertTrue($this->client->fresh()->hasTwoFactor());
    }

    public function test_stock_decrements_on_fulfillment_and_restores_on_terminate(): void
    {
        $this->product->update(['stock' => 2]);

        $invoice = $this->makeInvoice($this->client);
        app(BillingService::class)->markInvoicePaid($invoice, 'manual', 'txn-stock-1');

        $this->assertEquals(1, $this->product->fresh()->stock);

        $service = $this->client->services()->latest('id')->first();
        $this->assertNotNull($service);

        $this->assertTrue(app(ProvisioningService::class)->terminateServerNow($service));
        $this->assertEquals(2, $this->product->fresh()->stock);
    }

    public function test_checkout_rejects_when_stock_insufficient(): void
    {
        $this->product->update(['stock' => 0]);

        $this->actingAs($this->client)
            ->post(route('cart.add', $this->product), ['cycle' => 'monthly'])
            ->assertSessionHasErrors('stock');

        $this->expectException(HttpException::class);
        app(BillingService::class)->createOrder($this->client, [
            ['product_id' => $this->product->id, 'cycle' => 'monthly'],
        ]);
    }

    public function test_upgrade_moves_stock_between_products(): void
    {
        $this->product->update(['stock' => 1]);

        $bigger = Product::query()->create([
            'slug' => 'stock-big', 'name' => ['en' => 'Big', 'ar' => 'كبير'],
            'server_type' => 'none', 'active' => true, 'stock' => 5, 'settings' => [],
        ]);
        $bigger->prices()->create(['cycle' => 'monthly', 'price' => 200]);

        $invoice = $this->makeInvoice($this->client);
        app(BillingService::class)->markInvoicePaid($invoice, 'manual', 'txn-stock-2');
        $this->assertEquals(0, $this->product->fresh()->stock);

        $service = $this->client->services()->latest('id')->first();
        $this->assertNotNull($service);
        $this->assertTrue(app(ProvisioningService::class)->upgradeServerNow($service, $bigger));

        $this->assertEquals(1, $this->product->fresh()->stock);
        $this->assertEquals(4, $bigger->fresh()->stock);
        $this->assertEquals($bigger->id, $service->fresh()->product_id);
    }

    public function test_downgrade_is_free_and_applies_immediately(): void
    {
        $invoice = $this->makeInvoice($this->client);
        app(BillingService::class)->markInvoicePaid($invoice, 'manual', 'txn-down-1');
        $service = $this->client->services()->latest('id')->first();
        $this->assertNotNull($service);

        $cheaper = Product::query()->create([
            'slug' => 'cheap', 'name' => ['en' => 'Cheap', 'ar' => 'رخيص'],
            'server_type' => 'none', 'active' => true, 'settings' => [],
        ]);
        $cheaper->prices()->create(['cycle' => 'monthly', 'price' => 50]);

        $upgradeInvoice = app(BillingService::class)->createUpgradeInvoice($service, $cheaper);
        $this->assertEquals(0.0, (float) $upgradeInvoice->total);

        $this->assertTrue(app(BillingService::class)->payWithWallet($this->client, $upgradeInvoice));
        $this->assertEquals($cheaper->id, $service->fresh()->product_id);
    }

    public function test_notification_mail_is_logged(): void
    {
        Mail::fake();

        $this->assertTrue(app(NotificationService::class)->send('user.welcome', $this->client));

        $log = EmailLog::query()->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertEquals($this->client->email, $log->to_email);
        $this->assertEquals('user.welcome', $log->event);
        $this->assertEquals('sent', $log->status);
        $this->assertNotEmpty($log->subject);
    }

    public function test_custom_fields_flow_from_admin_to_storefront(): void
    {
        $def = CustomProperty::query()->create([
            'target' => 'product', 'name' => 'region_label', 'label' => 'Region label',
            'type' => 'text', 'required' => true, 'active' => true, 'sort' => 1,
        ]);

        // Required custom field missing -> product save is rejected.
        $this->actingAs($this->admin)
            ->post(route('admin.products.store'), [
                'trans' => [
                    'en' => ['name' => 'No Region', 'description' => ''],
                    'ar' => ['name' => 'بدون منطقة', 'description' => ''],
                ],
                'server_type' => 'none',
                'prices' => ['monthly' => 10],
                'active' => '1',
            ])
            ->assertSessionHasErrors('custom.'.$def->id);

        $this->actingAs($this->admin)
            ->post(route('admin.products.store'), [
                'trans' => [
                    'en' => ['name' => 'With Region', 'description' => ''],
                    'ar' => ['name' => 'مع منطقة', 'description' => ''],
                ],
                'server_type' => 'none',
                'prices' => ['monthly' => 10],
                'active' => '1',
                'custom' => [$def->id => 'EU West'],
            ])
            ->assertRedirect(route('admin.products.index'));

        $product = Product::query()->where('name->en', 'With Region')->firstOrFail();
        $this->assertEquals('EU West', $product->customFieldValues()['region_label'] ?? null);

        $this->actingAs($this->client)
            ->get(route('shop.show', $product->slug))
            ->assertOk()
            ->assertSee('Region label')
            ->assertSee('EU West');
    }

    public function test_upgrade_charge_is_capped_at_one_cycle_diff(): void
    {
        $pro = Product::query()->create([
            'slug' => 'pro-test', 'name' => ['en' => 'ProTest', 'ar' => 'برو'],
            'server_type' => 'none', 'active' => true, 'settings' => [],
        ]);
        $pro->prices()->create(['cycle' => 'monthly', 'price' => 250]);

        $service = Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $this->product->id,
            'cycle' => 'monthly',
            'status' => Service::STATUS_ACTIVE,
            'server_type' => 'none',
            'expires_at' => now()->addDays(90),
        ]);

        // $this->product is 100/month in the fixture; target is 250.
        // Even with 90 prepaid days left, the charge caps at one cycle.
        $invoice = app(BillingService::class)->createUpgradeInvoice($service, $pro);
        $this->assertEquals(150.0, (float) $invoice->total);
    }

    public function test_paid_invoice_stores_snapshot_row(): void
    {
        TaxRule::query()->create([
            'country' => 'US', 'name' => 'VAT', 'rate' => 10, 'active' => true,
        ]);

        $invoice = $this->makeInvoice($this->client);

        app(BillingService::class)->markInvoicePaid($invoice, 'manual', 'txn-snap-1');

        $snapshot = $invoice->fresh()->snapshotRecord;
        $this->assertNotNull($snapshot);
        $this->assertEquals($this->client->name, $snapshot->name);
        $this->assertEquals('VAT', $snapshot->tax_name);
        $this->assertEquals('10.00', (string) $snapshot->tax_rate);
        $this->assertEquals('US', $snapshot->tax_country);
        $this->assertNotEmpty($snapshot->bill_to);
        $this->assertEquals($this->client->email, $snapshot->properties['user']['email'] ?? null);
    }

    public function test_checkout_with_unconfigured_stripe_leaves_invoice_pending(): void
    {
        Setting::set('gateway.stripe.enabled', '1');
        // Deliberately no restricted_key stored.

        $this->actingAs($this->client)
            ->post(route('cart.add', $this->product), ['cycle' => 'monthly'])
            ->assertRedirect();

        $this->actingAs($this->client)
            ->post(route('checkout.store'), ['gateway' => 'stripe'])
            ->assertStatus(422);

        $invoice = Invoice::query()->latest('id')->firstOrFail();
        $this->assertEquals(Invoice::STATUS_PENDING, $invoice->status);
        $this->assertEquals(0, $this->client->services()->count());
    }
}
