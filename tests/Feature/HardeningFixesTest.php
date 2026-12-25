<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use App\Models\ActivityLog;
use App\Models\Coupon;
use App\Models\Currency;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Services\BillingService;
use App\Services\GatewayManager;
use App\Services\ProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HardeningFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');
        Role::findOrCreate('admin');
    }

    protected function makeUser(string $email = 'client@test.com', float $balance = 0): User
    {
        $user = User::query()->create([
            'name' => 'Client', 'email' => $email,
            'password' => 'password', 'balance' => $balance,
            'country' => 'US', 'email_verified_at' => now(),
        ]);
        $user->assignRole('client');

        return $user;
    }

    protected function makeProduct(string $slug = 'plan', string $serverType = 'none', float $price = 100): Product
    {
        $product = Product::query()->create([
            'slug' => $slug,
            'name' => ['ar' => 'باقة', 'en' => 'Plan'],
            'server_type' => $serverType,
            'setup_fee' => 0,
            'active' => true,
            'settings' => ['egg_id' => 3, 'node_id' => 2, 'memory' => 1024],
        ]);
        $product->prices()->create(['cycle' => 'monthly', 'price' => $price]);

        return $product;
    }

    public function test_disabled_gateway_is_unavailable_for_charging(): void
    {
        $gateways = app(GatewayManager::class);

        Setting::set('gateway.stripe.enabled', '0');
        $this->assertNotNull($gateways->find('stripe'));
        $this->assertNull($gateways->find('stripe', requireEnabled: true));

        Setting::set('gateway.stripe.enabled', '1');
        $this->assertNotNull($gateways->find('stripe', requireEnabled: true));
    }

    public function test_missing_driver_does_not_activate_service(): void
    {
        // Pterodactyl product but the driver is not enabled in settings:
        // provisioning must fail and leave the service pending.
        $product = $this->makeProduct(serverType: 'pterodactyl');
        $user = $this->makeUser(balance: 500);

        $billing = app(BillingService::class);
        $order = $billing->createOrder($user, [['product_id' => $product->id, 'cycle' => 'monthly']]);
        $invoice = $order->invoices()->latest()->firstOrFail();

        $this->assertTrue($billing->payWithWallet($user->fresh(), $invoice));

        $service = $user->services()->first();
        $this->assertEquals(Service::STATUS_PENDING, $service->status);
        $this->assertFalse(app(ProvisioningService::class)->createServer($service));
    }

    public function test_apply_refund_terminates_service_and_reverses_coupon(): void
    {
        $product = $this->makeProduct();
        $coupon = Coupon::query()->create([
            'code' => 'SAVE10', 'type' => 'percent', 'value' => 10,
            'scope' => 'all', 'active' => true,
        ]);
        $user = $this->makeUser(balance: 500);

        $billing = app(BillingService::class);
        $order = $billing->createOrder($user, [['product_id' => $product->id, 'cycle' => 'monthly']], 'SAVE10');
        $invoice = $order->invoices()->latest()->firstOrFail();
        $billing->payWithWallet($user->fresh(), $invoice);

        $this->assertEquals(1, $coupon->fresh()->used);
        $this->assertEquals(Service::STATUS_ACTIVE, $user->services()->first()->status);

        $billing->applyRefund($invoice->fresh());

        $this->assertEquals(Invoice::STATUS_REFUNDED, $invoice->fresh()->status);
        $this->assertEquals(0, $coupon->fresh()->used);
        $this->assertEquals(Service::STATUS_TERMINATED, $user->services()->first()->fresh()->status);
    }

    public function test_retry_fulfillment_does_not_double_credit_wallet_topup(): void
    {
        $user = $this->makeUser(balance: 10);
        $billing = app(BillingService::class);

        $invoice = $billing->createWalletTopupInvoice($user, 50);
        $billing->markInvoicePaid($invoice->fresh(), 'manual', 'manual-1', []);

        $this->assertEquals(60.0, (float) $user->fresh()->balance);

        $this->assertTrue($billing->retryFulfillment($invoice->fresh()));
        $this->assertEquals(60.0, (float) $user->fresh()->balance);
    }

    public function test_password_change_revokes_api_tokens(): void
    {
        $user = $this->makeUser();
        $user->createToken('bot', ['invoices:read']);
        $this->assertEquals(1, $user->tokens()->count());

        $this->actingAs($user)
            ->put(route('profile.password'), [
                'current_password' => 'password',
                'password' => 'new-secret-123',
                'password_confirmation' => 'new-secret-123',
            ])
            ->assertRedirect();

        $this->assertEquals(0, $user->fresh()->tokens()->count());
    }

    public function test_ticket_attachment_is_private_and_owner_only(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $owner = $this->makeUser('owner@test.com');
        $other = $this->makeUser('other@test.com');

        $ticket = Ticket::query()->create([
            'user_id' => $owner->id, 'subject' => 'Help', 'priority' => 'low', 'status' => 'open',
        ]);
        $reply = $ticket->replies()->create(['user_id' => $owner->id, 'message' => 'see file']);
        $attachment = $reply->attachments()->create([
            'path' => 'ticket-attachments/note.txt',
            'filename' => 'note.txt',
            'filesize' => 5,
            'mime_type' => 'text/plain',
        ]);
        Storage::disk('local')->put('ticket-attachments/note.txt', 'hello');

        $this->actingAs($owner)
            ->get(route('tickets.attachments.show', [$ticket, $attachment]))
            ->assertOk();

        $this->actingAs($other)
            ->get(route('tickets.attachments.show', [$ticket, $attachment]))
            ->assertForbidden();

        Storage::disk('public')->assertMissing('ticket-attachments/note.txt');
    }

    public function test_currency_exponents_for_gateway_amounts(): void
    {
        $this->assertEquals(2, Currency::exponent('USD'));
        $this->assertEquals(0, Currency::exponent('JPY'));
        $this->assertEquals(3, Currency::exponent('KWD'));

        $this->assertEquals(1000, Currency::gatewayUnits(1000, 'JPY'));
        $this->assertEquals(10500, Currency::gatewayUnits(10.5, 'KWD'));
        $this->assertEquals('10.500', Currency::gatewayValue(10.5, 'KWD'));
        $this->assertEquals('100', Currency::gatewayValue(100, 'JPY'));
    }

    public function test_partial_wallet_payment_on_invoice_pay(): void
    {
        Setting::set('gateway.manual.enabled', '1');
        Setting::set('gateway.manual.instructions', 'Send to 0100');
        Setting::set('gateway.manual.account_details', 'Vodafone Cash 0100');

        $product = $this->makeProduct();
        $user = $this->makeUser(balance: 40);

        $billing = app(BillingService::class);
        $order = $billing->createOrder($user, [['product_id' => $product->id, 'cycle' => 'monthly']]);
        $invoice = $order->invoices()->latest()->firstOrFail();
        $this->assertEquals(100.0, (float) $invoice->total);

        $this->actingAs($user)
            ->post(route('invoices.pay', $invoice), ['use_wallet' => true, 'gateway' => 'manual'])
            ->assertRedirect();

        $fresh = $invoice->fresh();
        $this->assertEquals(60.0, (float) $fresh->total);
        $this->assertEquals(40.0, (float) ($fresh->meta['wallet_paid'] ?? 0));
        $this->assertEquals(0.0, (float) $user->fresh()->balance);
    }

    public function test_failing_outgoing_webhook_does_not_break_payment(): void
    {
        Http::fake([
            'example.com/*' => Http::response(['error' => 'not found'], 404),
        ]);

        $product = $this->makeProduct();
        $user = $this->makeUser(balance: 500);

        $user->webhookEndpoints()->create([
            'name' => 'Broken hook',
            'url' => 'https://example.com/hook',
            'secret' => 'whsec_test',
            'events' => ['invoice.paid', 'invoice.created', 'service.created'],
            'active' => true,
        ]);

        $billing = app(BillingService::class);
        $order = $billing->createOrder($user, [['product_id' => $product->id, 'cycle' => 'monthly']]);
        $invoice = $order->invoices()->latest()->firstOrFail();

        // Sync queue runs the webhook job inline; its failure must not
        // bubble up and break the (already committed) payment.
        $this->assertTrue($billing->payWithWallet($user->fresh(), $invoice));
        $this->assertEquals(Invoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertEquals(Service::STATUS_ACTIVE, $user->services()->first()->status);
    }

    public function test_renewal_invoice_creation_is_not_duplicated(): void
    {
        $product = $this->makeProduct();
        $user = $this->makeUser();

        $service = Service::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'cycle' => 'monthly',
            'status' => Service::STATUS_ACTIVE,
            'server_type' => 'none',
            'expires_at' => now()->addDays(2),
        ]);

        $billing = app(BillingService::class);
        $first = $billing->createRenewalInvoice($service);
        $second = $billing->createRenewalInvoice($service->fresh());

        $this->assertEquals($first->id, $second->id);
        $this->assertEquals(1, Invoice::query()->where('service_id', $service->id)->where('type', Invoice::TYPE_RENEWAL)->count());
    }

    public function test_security_headers_are_present(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('X-Powered-By');
    }

    public function test_security_headers_tolerate_already_sent_output(): void
    {
        // header_remove() raises a warning once output has started;
        // the middleware must not turn that into a 500.
        ob_start();
        echo 'output already sent';

        try {
            $response = (new SecurityHeaders)->handle(
                Request::create('/'),
                fn () => new Response('ok')
            );
            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        } finally {
            ob_end_clean();
        }
    }

    public function test_sign_out_everywhere_revokes_tokens_but_keeps_session(): void
    {
        $user = $this->makeUser();
        $user->createToken('bot', ['invoices:read']);
        $this->assertEquals(1, $user->tokens()->count());

        $this->actingAs($user)
            ->post(route('security.logout-all'))
            ->assertRedirect();

        $this->assertEquals(0, $user->fresh()->tokens()->count());
        $this->assertAuthenticatedAs($user);
    }

    public function test_backup_command_writes_sqlite_backup(): void
    {
        Storage::fake('local');

        $tmp = tempnam(sys_get_temp_dir(), 'devliopay-db-');
        file_put_contents($tmp, 'fake-sqlite-content');
        config(['database.connections.sqlite.database' => $tmp]);

        try {
            $this->artisan('billing:backup')->assertExitCode(0);
        } finally {
            @unlink($tmp);
        }

        $files = Storage::disk('local')->files('backups');
        $this->assertCount(1, $files);
        $this->assertEquals('fake-sqlite-content', Storage::disk('local')->get($files[0]));
    }

    public function test_backup_command_files_option_zips_uploads(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('public')->put('products/plan.webp', 'IMG');
        Storage::disk('local')->put('invoice-proofs/proof.png', 'PROOF');
        Storage::disk('local')->put('ticket-attachments/note.txt', 'NOTE');

        $tmp = tempnam(sys_get_temp_dir(), 'devliopay-db-');
        file_put_contents($tmp, 'fake-sqlite-content');
        config(['database.connections.sqlite.database' => $tmp]);

        try {
            $this->artisan('billing:backup --files')->assertExitCode(0);
        } finally {
            @unlink($tmp);
        }

        $backups = Storage::disk('local')->files('backups');
        $zipRelative = collect($backups)->first(fn ($f) => str_starts_with(basename($f), 'files-'));
        $this->assertNotNull($zipRelative, 'A files-*.zip backup should exist alongside the database dump.');

        $zipTmp = tempnam(sys_get_temp_dir(), 'devliopay-zip-');
        file_put_contents($zipTmp, Storage::disk('local')->get($zipRelative));

        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($zipTmp) === true);
            $this->assertEquals('IMG', $zip->getFromName('public/products/plan.webp'));
            $this->assertEquals('PROOF', $zip->getFromName('private/invoice-proofs/proof.png'));
            $this->assertEquals('NOTE', $zip->getFromName('private/ticket-attachments/note.txt'));
            $zip->close();
        } finally {
            @unlink($zipTmp);
        }
    }

    public function test_prune_logs_removes_only_old_rows(): void
    {
        $oldActivity = ActivityLog::query()->create(['action' => 'old.action']);
        $oldActivity->forceFill(['created_at' => now()->subDays(100)])->save();
        $newActivity = ActivityLog::query()->create(['action' => 'new.action']);

        $oldEmail = EmailLog::query()->create([
            'to_email' => 'old@test.com', 'subject' => 'Old', 'event' => 'invoice.paid', 'status' => 'sent',
        ]);
        $oldEmail->forceFill(['created_at' => now()->subDays(100)])->save();
        $newEmail = EmailLog::query()->create([
            'to_email' => 'new@test.com', 'subject' => 'New', 'event' => 'invoice.paid', 'status' => 'sent',
        ]);

        $this->artisan('billing:prune-logs')->assertExitCode(0);

        $this->assertDatabaseMissing('activity_logs', ['id' => $oldActivity->id]);
        $this->assertDatabaseHas('activity_logs', ['id' => $newActivity->id]);
        $this->assertDatabaseMissing('email_logs', ['id' => $oldEmail->id]);
        $this->assertDatabaseHas('email_logs', ['id' => $newEmail->id]);

        $mid = ActivityLog::query()->create(['action' => 'mid.action']);
        $mid->forceFill(['created_at' => now()->subDays(10)])->save();

        $this->artisan('billing:prune-logs --days=7')->assertExitCode(0);
        $this->assertDatabaseMissing('activity_logs', ['id' => $mid->id]);
    }

    public function test_support_cannot_mark_paid_and_does_not_see_the_button(): void
    {
        Role::findOrCreate('support');

        $product = $this->makeProduct();
        $client = $this->makeUser('client2@test.com');
        $billing = app(BillingService::class);
        $order = $billing->createOrder($client, [['product_id' => $product->id, 'cycle' => 'monthly']]);
        $invoice = $order->invoices()->latest()->firstOrFail();

        $support = User::query()->create([
            'name' => 'Support', 'email' => 'support@test.com',
            'password' => 'password', 'email_verified_at' => now(),
        ]);
        $support->assignRole('support');

        $this->actingAs($support)
            ->post(route('admin.invoices.mark-paid', $invoice))
            ->assertForbidden();

        $this->actingAs($support)
            ->get(route('admin.invoices.show', $invoice))
            ->assertOk()
            ->assertDontSee('Mark paid');
    }
}
