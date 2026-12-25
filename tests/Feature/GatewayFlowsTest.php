<?php

namespace Tests\Feature;

use App\Mail\DevliopayMail;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SavedPaymentMethod;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Services\BillingService;
use App\Services\GatewayManager;
use Gateways\Manual\Gateway as ManualGateway;
use Gateways\PayPal\Gateway;
use Gateways\Stripe\Gateway as StripeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Spatie\Permission\Models\Role;
use Stripe\StripeClient;
use Tests\TestCase;

class GatewayFlowsTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
            'country' => 'US', 'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');

        $this->product = Product::query()->create([
            'slug' => 'plan', 'name' => ['en' => 'Plan', 'ar' => 'باقة'],
            'server_type' => 'none', 'setup_fee' => 0, 'active' => true,
        ]);
        $this->product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        Setting::set('gateway.stripe.enabled', '1');
        Setting::set('gateway.stripe.restricted_key', 'rk_test_fake');
        Setting::set('gateway.paypal.enabled', '1');
        Setting::set('gateway.paypal.client_id', 'pp_id');
        Setting::set('gateway.paypal.client_secret', 'pp_secret');
        Setting::set('gateway.paypal.mode', 'sandbox');
    }

    protected function makeInvoice(): Invoice
    {
        $order = app(BillingService::class)->createOrder($this->client, [
            ['product_id' => $this->product->id, 'cycle' => 'monthly'],
        ]);

        return $order->invoices()->latest()->firstOrFail();
    }

    /** Stripe gateway whose SDK client is replaced by a mock-backed real client shell. */
    protected function stripeGatewayWith(StripeClient $client): StripeGateway
    {
        $gateway = new class extends StripeGateway
        {
            public StripeClient $fakeClient;

            protected function client(): StripeClient
            {
                return $this->fakeClient;
            }
        };
        $gateway->fakeClient = $client;

        return $gateway;
    }

    protected function stripeClientWithSessions(Mockery\MockInterface $sessions): StripeClient
    {
        $client = new StripeClient('sk_test_fake');
        $checkout = Mockery::mock();
        $checkout->sessions = $sessions;
        $client->checkout = $checkout;

        return $client;
    }

    /** Gateway double whose setup flow completes with the given card. */
    protected function gatewayForSetup(User $user, string $sessionId, string $pmId, string $customerId, object $card): StripeGateway
    {
        $session = (object) [
            'status' => 'complete',
            'customer' => $customerId,
            'setup_intent' => 'seti_'.$pmId,
            'metadata' => (object) ['type' => 'setup', 'user_id' => (string) $user->id],
        ];
        $sessions = Mockery::mock();
        $sessions->shouldReceive('retrieve')->with($sessionId)->once()->andReturn($session);

        $client = $this->stripeClientWithSessions($sessions);
        $intents = Mockery::mock();
        $intents->shouldReceive('retrieve')->with('seti_'.$pmId)->once()->andReturn((object) ['payment_method' => $pmId]);
        $client->setupIntents = $intents;
        $pms = Mockery::mock();
        $pms->shouldReceive('retrieve')->with($pmId)->once()->andReturn((object) ['card' => $card]);
        $client->paymentMethods = $pms;

        return $this->stripeGatewayWith($client);
    }

    public function test_stripe_verify_checkout_session_marks_invoice_paid(): void
    {
        $invoice = $this->makeInvoice();

        $session = (object) [
            'payment_status' => 'paid',
            'currency' => 'usd',
            'amount_total' => 10000,
            'payment_intent' => 'pi_verify_1',
            'metadata' => (object) ['invoice_id' => (string) $invoice->id],
        ];

        $sessions = Mockery::mock();
        $sessions->shouldReceive('retrieve')->with('cs_test_1')->once()->andReturn($session);

        $gateway = $this->stripeGatewayWith($this->stripeClientWithSessions($sessions));

        $result = $gateway->verifyCheckoutSession('cs_test_1', (int) $invoice->id);

        $this->assertTrue($result['ok']);
        $this->assertEquals(Invoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id, 'gateway' => 'stripe', 'txn_id' => 'pi_verify_1', 'status' => 'succeeded',
        ]);
        $this->assertEquals(Service::STATUS_ACTIVE, $this->client->services()->first()->status);
    }

    public function test_stripe_verify_rejects_amount_mismatch(): void
    {
        $invoice = $this->makeInvoice();

        $session = (object) [
            'payment_status' => 'paid',
            'currency' => 'usd',
            'amount_total' => 9999,
            'payment_intent' => 'pi_bad',
            'metadata' => (object) ['invoice_id' => (string) $invoice->id],
        ];

        $sessions = Mockery::mock();
        $sessions->shouldReceive('retrieve')->once()->andReturn($session);

        $gateway = $this->stripeGatewayWith($this->stripeClientWithSessions($sessions));

        $result = $gateway->verifyCheckoutSession('cs_test_2', (int) $invoice->id);

        $this->assertFalse($result['ok']);
        $this->assertEquals(Invoice::STATUS_PENDING, $invoice->fresh()->status);
    }

    public function test_stripe_refund_applies_local_reversal(): void
    {
        $invoice = $this->makeInvoice();
        app(BillingService::class)->markInvoicePaid($invoice->fresh(), 'stripe', 'pi_refund_1', []);
        $this->assertEquals(Service::STATUS_ACTIVE, $this->client->services()->first()->status);

        $client = new StripeClient('sk_test_fake');
        $refunds = Mockery::mock();
        $refunds->shouldReceive('create')->with(Mockery::on(
            fn ($args) => ($args['payment_intent'] ?? null) === 'pi_refund_1'
        ))->once()->andReturn((object) ['id' => 're_1']);
        $client->refunds = $refunds;

        $gateway = $this->stripeGatewayWith($client);
        $result = $gateway->refund($invoice->fresh());

        $this->assertTrue($result['ok']);
        $this->assertEquals(Invoice::STATUS_REFUNDED, $invoice->fresh()->status);
        $this->assertEquals('refunded', Payment::query()->where('txn_id', 'pi_refund_1')->value('status'));
        $this->assertEquals(Service::STATUS_TERMINATED, $this->client->services()->first()->fresh()->status);
    }

    public function test_stripe_charge_success_pays_invoice(): void
    {
        $this->client->forceFill(['stripe_customer_id' => 'cus_1', 'stripe_pm_id' => 'pm_1'])->save();
        $invoice = $this->makeInvoice();

        $client = new StripeClient('sk_test_fake');
        $intent = Mockery::mock();
        $intent->id = 'pi_charge_1';
        $intent->status = 'succeeded';
        $intent->shouldReceive('toArray')->andReturn(['id' => 'pi_charge_1', 'status' => 'succeeded']);
        $intents = Mockery::mock();
        $intents->shouldReceive('create')->once()->andReturn($intent);
        $client->paymentIntents = $intents;

        $gateway = $this->stripeGatewayWith($client);

        $this->assertTrue($gateway->charge($invoice->fresh(), $this->client->fresh()));
        $this->assertEquals(Invoice::STATUS_PAID, $invoice->fresh()->status);
    }

    public function test_stripe_charge_failure_is_recorded_and_notifies(): void
    {
        Mail::fake();

        $this->client->forceFill(['stripe_customer_id' => 'cus_1', 'stripe_pm_id' => 'pm_1'])->save();
        $invoice = $this->makeInvoice();

        $client = new StripeClient('sk_test_fake');
        $intents = Mockery::mock();
        $intents->shouldReceive('create')->once()->andThrow(new \Exception('Your card was declined.'));
        $client->paymentIntents = $intents;

        $gateway = $this->stripeGatewayWith($client);

        $this->assertFalse($gateway->charge($invoice->fresh(), $this->client->fresh()));
        $this->assertEquals(Invoice::STATUS_PENDING, $invoice->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id, 'gateway' => 'stripe', 'status' => 'failed',
        ]);
        Mail::assertQueued(DevliopayMail::class);
    }

    public function test_stripe_verify_setup_session_stores_card(): void
    {
        $session = (object) [
            'status' => 'complete',
            'customer' => 'cus_saved_1',
            'setup_intent' => 'seti_1',
            'metadata' => (object) ['type' => 'setup', 'user_id' => (string) $this->client->id],
        ];

        $sessions = Mockery::mock();
        $sessions->shouldReceive('retrieve')->with('cs_setup_1')->once()->andReturn($session);

        $client = $this->stripeClientWithSessions($sessions);
        $intents = Mockery::mock();
        $intents->shouldReceive('retrieve')->with('seti_1')->once()->andReturn((object) ['payment_method' => 'pm_saved_1']);
        $client->setupIntents = $intents;
        $pms = Mockery::mock();
        $pms->shouldReceive('retrieve')->with('pm_saved_1')->once()
            ->andReturn((object) ['card' => (object) ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2034]]);
        $client->paymentMethods = $pms;

        $gateway = $this->stripeGatewayWith($client);

        $this->assertTrue($gateway->verifySetupSession('cs_setup_1', $this->client)['ok']);
        $this->assertEquals('cus_saved_1', $this->client->fresh()->stripe_customer_id);
        $this->assertEquals('pm_saved_1', $this->client->fresh()->stripe_pm_id);
        $row = SavedPaymentMethod::query()->where('user_id', $this->client->id)->first();
        $this->assertEquals('pm_saved_1', $row->gateway_pm_id);
        $this->assertEquals('visa', $row->brand);
        $this->assertEquals('4242', $row->last4);
        $this->assertTrue($row->is_default);

        // Sessions created without an explicit customer leave
        // session->customer empty; the id must come from the SetupIntent.
        $nocust = User::query()->create([
            'name' => 'NoCust', 'email' => 'nocust@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $session2 = (object) [
            'status' => 'complete',
            'customer' => null,
            'setup_intent' => 'seti_2',
            'metadata' => (object) ['type' => 'setup', 'user_id' => (string) $nocust->id],
        ];
        $sessions3 = Mockery::mock();
        $sessions3->shouldReceive('retrieve')->with('cs_setup_2')->once()->andReturn($session2);
        $client3 = $this->stripeClientWithSessions($sessions3);
        $intents3 = Mockery::mock();
        $intents3->shouldReceive('retrieve')->with('seti_2')->once()
            ->andReturn((object) ['payment_method' => 'pm_2', 'customer' => 'cus_from_intent']);
        $client3->setupIntents = $intents3;
        $pms3 = Mockery::mock();
        $pms3->shouldReceive('retrieve')->with('pm_2')->once()
            ->andReturn((object) ['card' => (object) ['brand' => 'mastercard', 'last4' => '5555', 'exp_month' => 3, 'exp_year' => 2031]]);
        $client3->paymentMethods = $pms3;
        $gateway3 = $this->stripeGatewayWith($client3);

        $this->assertTrue($gateway3->verifySetupSession('cs_setup_2', $nocust)['ok']);
        $this->assertEquals('cus_from_intent', $nocust->fresh()->stripe_customer_id);
        $this->assertEquals('pm_2', $nocust->fresh()->stripe_pm_id);

        // A session belonging to someone else is rejected.
        $other = User::query()->create([
            'name' => 'Other', 'email' => 'other@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $sessions2 = Mockery::mock();
        $sessions2->shouldReceive('retrieve')->with('cs_setup_1')->once()->andReturn($session);
        $client2 = $this->stripeClientWithSessions($sessions2);
        $client2->setupIntents = Mockery::mock();
        $gateway2 = $this->stripeGatewayWith($client2);
        $this->assertFalse($gateway2->verifySetupSession('cs_setup_1', $other)['ok']);
    }

    public function test_create_billing_agreement_creates_stripe_customer_first(): void
    {
        $user = User::query()->create([
            'name' => 'NewCust', 'email' => 'newcust@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);

        $customers = Mockery::mock();
        $customers->shouldReceive('create')
            ->once()
            ->with(Mockery::on(fn ($params) => ($params['email'] ?? null) === 'newcust@test.com'))
            ->andReturn((object) ['id' => 'cus_created_1']);

        $sessions = Mockery::mock();
        $sessions->shouldReceive('create')
            ->once()
            ->with(Mockery::on(function ($params) {
                // Newer Stripe API versions: setup sessions require an
                // explicit currency and no longer accept
                // payment_method_types; session must carry the customer.
                return ($params['mode'] ?? null) === 'setup'
                    && ($params['customer'] ?? null) === 'cus_created_1'
                    && ! empty($params['currency'])
                    && ! array_key_exists('payment_method_types', $params);
            }))
            ->andReturn((object) ['url' => 'https://checkout.stripe.com/setup/1']);

        $client = $this->stripeClientWithSessions($sessions);
        $client->customers = $customers;

        $gateway = $this->stripeGatewayWith($client);

        $this->assertSame('https://checkout.stripe.com/setup/1', $gateway->createBillingAgreement($user));
        $this->assertEquals('cus_created_1', $user->fresh()->stripe_customer_id);
    }

    public function test_second_saved_card_keeps_first_as_default(): void
    {
        $visa = (object) ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2034];
        $mc = (object) ['brand' => 'mastercard', 'last4' => '5555', 'exp_month' => 3, 'exp_year' => 2031];

        $this->gatewayForSetup($this->client, 'cs_one', 'pm_one', 'cus_multi', $visa)
            ->verifySetupSession('cs_one', $this->client);
        $this->gatewayForSetup($this->client, 'cs_two', 'pm_two', 'cus_multi', $mc)
            ->verifySetupSession('cs_two', $this->client);

        $cards = $this->client->fresh()->savedPaymentMethods()->get();
        $this->assertCount(2, $cards);
        $this->assertEquals('pm_one', $cards->firstWhere('is_default', true)->gateway_pm_id);
        $this->assertEquals('pm_one', $this->client->fresh()->stripe_pm_id);

        // Re-verifying the same session (page refresh) must not duplicate.
        $this->gatewayForSetup($this->client, 'cs_one_again', 'pm_one', 'cus_multi', $visa)
            ->verifySetupSession('cs_one_again', $this->client);
        $this->assertCount(2, $this->client->fresh()->savedPaymentMethods);
    }

    public function test_default_and_destroy_card_routes_manage_multiple_cards(): void
    {
        $this->client->forceFill(['stripe_customer_id' => 'cus_multi'])->save();

        $first = SavedPaymentMethod::factory()->for($this->client)->defaultCard()->create(['gateway_pm_id' => 'pm_first']);
        $second = SavedPaymentMethod::factory()->for($this->client)->create(['gateway_pm_id' => 'pm_second']);
        SavedPaymentMethod::syncLegacyColumns($this->client);
        $this->assertEquals('pm_first', $this->client->fresh()->stripe_pm_id);

        $other = User::query()->create([
            'name' => 'Other', 'email' => 'other2@test.com', 'password' => 'password', 'email_verified_at' => now(),
        ]);
        $foreign = SavedPaymentMethod::factory()->for($other)->defaultCard()->create();

        $this->actingAs($this->client)
            ->post(route('wallet.cards.default', $foreign))
            ->assertNotFound();

        $this->actingAs($this->client)
            ->from(route('wallet.cards'))
            ->post(route('wallet.cards.default', $second))
            ->assertRedirect(route('wallet.cards'));
        $this->assertTrue($second->fresh()->is_default);
        $this->assertFalse($first->fresh()->is_default);
        $this->assertEquals('pm_second', $this->client->fresh()->stripe_pm_id);

        $this->actingAs($this->client)
            ->from(route('wallet.cards'))
            ->delete(route('wallet.cards.destroy', $second))
            ->assertRedirect(route('wallet.cards'));
        $this->assertTrue($first->fresh()->is_default);
        $this->assertEquals('pm_first', $this->client->fresh()->stripe_pm_id);

        $this->actingAs($this->client)
            ->from(route('wallet.cards'))
            ->delete(route('wallet.cards.destroy', $first))
            ->assertRedirect(route('wallet.cards'));
        $this->assertNull($this->client->fresh()->stripe_pm_id);
        $this->assertEquals('cus_multi', $this->client->fresh()->stripe_customer_id);
    }

    public function test_charge_uses_default_saved_card(): void
    {
        $this->client->forceFill(['stripe_customer_id' => 'cus_1', 'stripe_pm_id' => 'pm_legacy'])->save();
        SavedPaymentMethod::factory()->for($this->client)->defaultCard()->create(['gateway_pm_id' => 'pm_first']);
        $second = SavedPaymentMethod::factory()->for($this->client)->create(['gateway_pm_id' => 'pm_second']);
        $second->markAsDefault();
        $invoice = $this->makeInvoice();

        $client = new StripeClient('sk_test_fake');
        $intent = Mockery::mock();
        $intent->id = 'pi_default_1';
        $intent->status = 'succeeded';
        $intent->shouldReceive('toArray')->andReturn(['id' => 'pi_default_1', 'status' => 'succeeded']);
        $intents = Mockery::mock();
        $intents->shouldReceive('create')
            ->once()
            ->with(Mockery::on(fn ($params) => ($params['payment_method'] ?? null) === 'pm_second' && ($params['customer'] ?? null) === 'cus_1'), Mockery::any())
            ->andReturn($intent);
        $client->paymentIntents = $intents;

        $gateway = $this->stripeGatewayWith($client);

        $this->assertTrue($gateway->charge($invoice->fresh(), $this->client->fresh()));
        $this->assertEquals(Invoice::STATUS_PAID, $invoice->fresh()->status);
    }

    public function test_legacy_single_card_materializes_on_cards_page(): void
    {
        $this->client->forceFill(['stripe_customer_id' => 'cus_legacy', 'stripe_pm_id' => 'pm_legacy'])->save();

        $this->actingAs($this->client)
            ->get(route('wallet.cards'))
            ->assertOk()
            ->assertSee('card-brand', false)
            ->assertDontSee('pm_legacy', false);

        $this->assertDatabaseHas('saved_payment_methods', [
            'user_id' => $this->client->id,
            'gateway_pm_id' => 'pm_legacy',
            'is_default' => true,
        ]);
    }

    public function test_manual_claim_stores_proof_and_notifies_staff(): void
    {
        Storage::fake('local');
        Mail::fake();

        Role::findOrCreate('admin');
        $admin = User::query()->create([
            'name' => 'Boss', 'email' => 'boss@test.com', 'password' => 'password', 'email_verified_at' => now(),
        ]);
        $admin->assignRole('admin');

        Setting::set('gateway.manual.enabled', '1');
        Setting::set('gateway.manual.instructions', 'Send to 0100');
        Setting::set('gateway.manual.account_details', 'Vodafone Cash 0100');

        $invoice = $this->makeInvoice();
        $invoice->update(['gateway' => 'manual', 'gateway_ref' => 'manual-'.$invoice->id]);

        $response = $this->actingAs($this->client)
            ->from(route('invoices.show', $invoice))
            ->post(route('invoices.manual-claim', $invoice), [
                'reference' => 'TXN-12345',
                'proof' => UploadedFile::fake()->create('receipt.pdf', 12, 'application/pdf'),
            ]);

        $response->assertRedirect(route('invoices.show', $invoice))->assertSessionHas('status');

        $claim = $invoice->fresh()->meta['manual_claim'];
        $this->assertEquals('TXN-12345', $claim['reference']);
        $this->assertNotEmpty($claim['claimed_at']);
        Storage::disk('local')->assertExists($claim['proof_path']);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'invoice.manual_claimed',
            'subject_type' => Invoice::class,
            'subject_id' => $invoice->id,
        ]);
        Mail::assertQueued(DevliopayMail::class);
    }

    public function test_manual_claim_guards(): void
    {
        Storage::fake('local');

        $stripeInvoice = $this->makeInvoice();
        $stripeInvoice->update(['gateway' => 'stripe']);

        $this->actingAs($this->client)
            ->post(route('invoices.manual-claim', $stripeInvoice), ['reference' => 'X'])
            ->assertStatus(422);

        $other = User::query()->create([
            'name' => 'Other', 'email' => 'other3@test.com', 'password' => 'password', 'email_verified_at' => now(),
        ]);
        $manualInvoice = $this->makeInvoice();
        $manualInvoice->update(['gateway' => 'manual']);

        $this->actingAs($other)
            ->post(route('invoices.manual-claim', $manualInvoice), ['reference' => 'X'])
            ->assertForbidden();
    }

    public function test_admin_proof_download_and_mark_paid_once(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('invoice-proofs/receipt.pdf', 'PDFDATA');

        Role::findOrCreate('admin');
        Role::findOrCreate('accountant');
        $accountant = User::query()->create([
            'name' => 'Acc', 'email' => 'acc@test.com', 'password' => 'password', 'email_verified_at' => now(),
        ]);
        $accountant->assignRole('accountant');

        $invoice = $this->makeInvoice();
        $invoice->update([
            'gateway' => 'manual',
            'gateway_ref' => 'manual-'.$invoice->id,
            'meta' => ['manual_claim' => [
                'reference' => 'TXN-9',
                'claimed_at' => now()->toIso8601String(),
                'proof_path' => 'invoice-proofs/receipt.pdf',
                'proof_name' => 'receipt.pdf',
            ]],
        ]);

        $download = $this->actingAs($accountant)->get(route('admin.invoices.proof', $invoice))->assertOk();
        $this->assertStringContainsString('receipt.pdf', (string) $download->headers->get('Content-Disposition'));

        $this->actingAs($this->client)
            ->get(route('admin.invoices.proof', $invoice))
            ->assertForbidden();

        $this->actingAs($accountant)
            ->from(route('admin.invoices.show', $invoice))
            ->post(route('admin.invoices.mark-paid', $invoice))
            ->assertRedirect(route('admin.invoices.show', $invoice));

        $this->assertEquals(Invoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id, 'gateway' => 'manual', 'status' => 'succeeded',
        ]);

        // Second approval is a no-op error, not a duplicate log/payment.
        $this->actingAs($accountant)
            ->from(route('admin.invoices.show', $invoice))
            ->post(route('admin.invoices.mark-paid', $invoice))
            ->assertSessionHasErrors('invoice');

        $this->assertEquals(1, ActivityLog::query()->where('action', 'invoice.marked_paid')->count());
        $this->assertEquals(1, Payment::query()->where('invoice_id', $invoice->id)->where('gateway', 'manual')->count());
    }

    public function test_admin_invoices_claimed_filter(): void
    {
        Role::findOrCreate('admin');
        $admin = User::query()->create([
            'name' => 'Boss', 'email' => 'boss2@test.com', 'password' => 'password', 'email_verified_at' => now(),
        ]);
        $admin->assignRole('admin');

        $claimed = $this->makeInvoice();
        $claimed->update([
            'gateway' => 'manual',
            'meta' => ['manual_claim' => ['reference' => 'TXN-F', 'claimed_at' => now()->toIso8601String()]],
        ]);
        $unclaimed = $this->makeInvoice();
        $unclaimed->update(['gateway' => 'manual']);

        $this->actingAs($admin)
            ->get(route('admin.invoices.index', ['claimed' => 1]))
            ->assertOk()
            ->assertSee($claimed->displayNumber())
            ->assertDontSee($unclaimed->displayNumber());
    }

    public function test_manual_pay_refuses_when_unconfigured(): void
    {
        Setting::set('gateway.manual.enabled', '1');
        Setting::query()->whereIn('key', ['gateway.manual.instructions', 'gateway.manual.account_details'])->delete();

        $invoice = $this->makeInvoice();

        $this->actingAs($this->client)
            ->post(route('invoices.pay', $invoice), ['gateway' => 'manual'])
            ->assertStatus(422);
    }

    public function test_invoice_page_renders_payment_modal(): void
    {
        $invoice = $this->makeInvoice();
        $invoice->update(['gateway' => 'manual']);

        $this->actingAs($this->client)
            ->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('id="payModal"', false)
            ->assertSee('data-open-pay', false)
            ->assertSee('pm-claim-reference', false);
    }

    public function test_auto_renew_charges_stripe_regardless_of_invoice_gateway(): void
    {
        $invoice = $this->makeInvoice();
        $invoice->update(['gateway' => 'manual']);

        $gateway = Mockery::mock();
        $gateway->shouldReceive('supportsBillingAgreements')->once()->andReturnTrue();
        $gateway->shouldReceive('charge')->once()->andReturnTrue();

        $manager = Mockery::mock();
        $manager->shouldReceive('find')->once()->with('stripe', true)->andReturn($gateway);
        $this->app->instance(GatewayManager::class, $manager);

        $this->actingAs($this->client)
            ->post(route('invoices.auto-renew', $invoice))
            ->assertRedirect(route('invoices.show', $invoice))
            ->assertSessionHas('status', __('Charged to saved card.'));
    }

    public function test_auto_renew_failure_message_maps_stripe_codes(): void
    {
        $invoice = $this->makeInvoice();
        $invoice->update(['gateway' => 'manual']);

        Payment::query()->create([
            'invoice_id' => $invoice->id, 'gateway' => 'stripe', 'txn_id' => null,
            'amount' => $invoice->total, 'currency' => $invoice->currency, 'status' => 'failed',
            'raw' => ['failure' => 'Your card was declined.', 'code' => 'card_declined', 'auto_renew' => true],
        ]);

        $gateway = Mockery::mock();
        $gateway->shouldReceive('supportsBillingAgreements')->andReturnTrue();
        $gateway->shouldReceive('charge')->andReturnFalse();

        $manager = Mockery::mock();
        $manager->shouldReceive('find')->with('stripe', true)->andReturn($gateway);
        $this->app->instance(GatewayManager::class, $manager);

        $this->actingAs($this->client)
            ->post(route('invoices.auto-renew', $invoice))
            ->assertSessionHasErrors(['gateway' => __('Your saved card was declined. Try another card or pay manually.')]);

        Payment::query()->create([
            'invoice_id' => $invoice->id, 'gateway' => 'stripe', 'txn_id' => null,
            'amount' => $invoice->total, 'currency' => $invoice->currency, 'status' => 'failed',
            'raw' => ['failure' => 'The card requires authentication.', 'code' => 'authentication_required', 'auto_renew' => true],
        ]);

        $this->actingAs($this->client)
            ->post(route('invoices.auto-renew', $invoice))
            ->assertSessionHasErrors(['gateway' => __('Your card needs verification. Pay via the Stripe checkout to confirm it.')]);
    }

    public function test_paypal_completed_with_wrong_amount_is_recorded_not_paid(): void
    {
        $invoice = $this->makeInvoice();
        $invoice->update(['gateway' => 'paypal', 'gateway_ref' => 'ORDER777']);

        Http::fake([
            'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'tok'], 200),
            'api-m.sandbox.paypal.com/v2/checkout/orders/ORDER777' => Http::response([
                'id' => 'ORDER777',
                'status' => 'COMPLETED',
                'purchase_units' => [[
                    'custom_id' => (string) $invoice->id,
                    'payments' => ['captures' => [[
                        'id' => 'CAPBAD',
                        'amount' => ['value' => '1.00', 'currency_code' => 'USD'],
                    ]]],
                ]],
            ], 200),
        ]);

        $gateway = new Gateway;
        $result = $gateway->verifyCheckoutSession('ORDER777', (int) $invoice->id);

        $this->assertFalse($result['ok']);
        $this->assertEquals(Invoice::STATUS_PENDING, $invoice->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id, 'gateway' => 'paypal', 'status' => 'failed',
        ]);
    }

    public function test_paypal_capture_with_wrong_amount_is_recorded_not_paid(): void
    {
        $invoice = $this->makeInvoice();
        $invoice->update(['gateway' => 'paypal', 'gateway_ref' => 'ORDER888']);

        Http::fake([
            'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'tok'], 200),
            'api-m.sandbox.paypal.com/v2/checkout/orders/ORDER888' => Http::response([
                'id' => 'ORDER888',
                'status' => 'APPROVED',
                'purchase_units' => [[
                    'custom_id' => (string) $invoice->id,
                    'reference_id' => (string) $invoice->id,
                ]],
            ], 200),
            'api-m.sandbox.paypal.com/v2/checkout/orders/ORDER888/capture' => Http::response([
                'id' => 'ORDER888',
                'status' => 'COMPLETED',
                'purchase_units' => [[
                    'reference_id' => (string) $invoice->id,
                    'payments' => ['captures' => [[
                        'id' => 'CAPBAD2',
                        'custom_id' => (string) $invoice->id,
                        'amount' => ['value' => '2.00', 'currency_code' => 'USD'],
                    ]]],
                ]],
            ], 200),
        ]);

        $gateway = new Gateway;
        $result = $gateway->verifyCheckoutSession('ORDER888', (int) $invoice->id);

        $this->assertFalse($result['ok']);
        $this->assertEquals(Invoice::STATUS_PENDING, $invoice->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id, 'gateway' => 'paypal', 'status' => 'failed',
        ]);
    }

    public function test_paypal_refund_success_reverses_invoice(): void
    {
        $invoice = $this->makeInvoice();
        app(BillingService::class)->markInvoicePaid($invoice->fresh(), 'paypal', 'CAPREF', []);
        $this->assertEquals(Service::STATUS_ACTIVE, $this->client->services()->first()->status);

        Http::fake([
            'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'tok'], 200),
            'api-m.sandbox.paypal.com/v2/payments/captures/CAPREF/refund' => Http::response(['id' => 'REF1', 'status' => 'COMPLETED'], 201),
        ]);

        $gateway = new Gateway;
        $result = $gateway->refund($invoice->fresh());

        $this->assertTrue($result['ok']);
        $this->assertEquals(Invoice::STATUS_REFUNDED, $invoice->fresh()->status);
        $this->assertEquals(Service::STATUS_TERMINATED, $this->client->services()->first()->fresh()->status);
    }

    public function test_manual_gateway_basics(): void
    {
        Setting::set('gateway.manual.instructions', 'Send to 0100');
        Setting::set('gateway.manual.account_details', 'Vodafone Cash 0100');

        $invoice = $this->makeInvoice();
        $gateway = new ManualGateway;

        $url = $gateway->pay($invoice->fresh());
        $this->assertEquals(route('invoices.show', $invoice), $url);
        $this->assertEquals('manual-'.$invoice->id, $invoice->fresh()->gateway_ref);

        $this->assertFalse($gateway->refund($invoice->fresh())['ok']);
        $this->assertTrue($gateway->testConnection()['ok']);
        $this->assertFalse($gateway->verifyCheckoutSession('manual-'.$invoice->id, (int) $invoice->id)['ok']);
        $this->assertFalse($gateway->supportsBillingAgreements());
        $this->assertFalse($gateway->charge($invoice->fresh(), $this->client));
    }

    public function test_stripe_http_webhook_with_valid_signature_pays_invoice(): void
    {
        Setting::set('gateway.stripe.webhook_secret', 'whsec_testsecret');
        $invoice = $this->makeInvoice();

        $payload = json_encode([
            'id' => 'evt_http_1',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_http_1',
                'payment_intent' => 'pi_http_1',
                'payment_status' => 'paid',
                'currency' => 'usd',
                'amount_total' => 10000,
                'metadata' => ['invoice_id' => (string) $invoice->id],
            ]],
        ]);

        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_testsecret');

        $this->call('POST', '/webhooks/stripe', [], [], [], [
            'HTTP_Stripe-Signature' => 't='.$timestamp.',v1='.$signature,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertEquals(Invoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id, 'txn_id' => 'pi_http_1', 'status' => 'succeeded',
        ]);
    }

    public function test_stripe_http_webhook_with_bad_signature_is_rejected(): void
    {
        Setting::set('gateway.stripe.webhook_secret', 'whsec_testsecret');
        $invoice = $this->makeInvoice();

        $payload = json_encode([
            'id' => 'evt_http_2',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_http_2',
                'payment_intent' => 'pi_http_2',
                'metadata' => ['invoice_id' => (string) $invoice->id],
            ]],
        ]);

        $this->call('POST', '/webhooks/stripe', [], [], [], [
            'HTTP_Stripe-Signature' => 't='.time().',v1=deadbeef',
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertStatus(400);

        $this->assertEquals(Invoice::STATUS_PENDING, $invoice->fresh()->status);
    }

    public function test_stripe_test_connection_and_auto_webhook(): void
    {
        config(['app.url' => 'https://example.com']);
        app('url')->forceRootUrl('https://example.com');
        app('url')->forceScheme('https');

        $client = new StripeClient('sk_test_fake');
        $endpoints = Mockery::mock();
        $endpoints->shouldReceive('all')->with(['limit' => 1])->once()->andReturn([]);
        $endpoints->shouldReceive('all')->with(['limit' => 100])->once()->andReturn([
            (object) ['id' => 'we_old', 'url' => 'https://example.com/webhooks/stripe'],
            (object) ['id' => 'we_keep', 'url' => 'https://example.com/other-hook'],
        ]);
        $endpoints->shouldReceive('delete')->with('we_old')->once()->andReturn((object) ['id' => 'we_old', 'deleted' => true]);
        $endpoints->shouldReceive('create')->once()->andReturn((object) ['id' => 'we_new', 'secret' => 'whsec_newsecret']);
        $client->webhookEndpoints = $endpoints;

        $gateway = $this->stripeGatewayWith($client);

        $conn = $gateway->testConnection();
        $this->assertTrue($conn['ok']);

        $auto = $gateway->autoConfigureWebhook();
        $this->assertTrue($auto['ok']);
        $this->assertEquals('whsec_newsecret', Setting::get('gateway.stripe.webhook_secret'));
        $this->assertEquals('we_new', Setting::get('gateway.stripe.webhook_endpoint_id'));
    }

    public function test_paypal_http_webhook_completed_pays_invoice(): void
    {
        Setting::set('gateway.paypal.webhook_id', 'WH-TEST');
        $invoice = $this->makeInvoice();
        $invoice->update(['gateway' => 'paypal', 'gateway_ref' => 'ORDERHTTP']);

        Http::fake([
            'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'tok'], 200),
            'api-m.sandbox.paypal.com/v1/notifications/verify-webhook-signature' => Http::response(['verification_status' => 'VERIFIED'], 200),
            'api-m.sandbox.paypal.com/v2/payments/captures/CAPHTTP' => Http::response([
                'status' => 'COMPLETED',
                'amount' => ['value' => '100.00', 'currency_code' => 'USD'],
                'custom_id' => (string) $invoice->id,
            ], 200),
        ]);

        $payload = json_encode([
            'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
            'resource' => [
                'id' => 'CAPHTTP',
                'custom_id' => (string) $invoice->id,
                'amount' => ['value' => '100.00', 'currency_code' => 'USD'],
            ],
        ]);

        $this->call('POST', '/webhooks/paypal', [], [], [], [
            'HTTP_PAYPAL_TRANSMISSION_ID' => 'tx1',
            'HTTP_PAYPAL_TRANSMISSION_TIME' => '2026-01-01T00:00:00Z',
            'HTTP_PAYPAL_CERT_URL' => 'https://example.com/cert',
            'HTTP_PAYPAL_AUTH_ALGO' => 'SHA256withRSA',
            'HTTP_PAYPAL_TRANSMISSION_SIG' => 'sig',
            'CONTENT_TYPE' => 'application/json',
        ], $payload)
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertEquals(Invoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id, 'txn_id' => 'CAPHTTP', 'status' => 'succeeded',
        ]);
    }

    public function test_paypal_http_webhook_with_unverified_signature_is_rejected(): void
    {
        Setting::set('gateway.paypal.webhook_id', 'WH-TEST');
        $invoice = $this->makeInvoice();

        Http::fake([
            'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'tok'], 200),
            'api-m.sandbox.paypal.com/v1/notifications/verify-webhook-signature' => Http::response(['verification_status' => 'FAILURE'], 200),
        ]);

        $payload = json_encode([
            'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
            'resource' => [
                'id' => 'CAPX',
                'custom_id' => (string) $invoice->id,
                'amount' => ['value' => '100.00', 'currency_code' => 'USD'],
            ],
        ]);

        $this->call('POST', '/webhooks/paypal', [], [], [], [
            'HTTP_PAYPAL_TRANSMISSION_ID' => 'tx1',
            'HTTP_PAYPAL_TRANSMISSION_TIME' => '2026-01-01T00:00:00Z',
            'HTTP_PAYPAL_CERT_URL' => 'https://example.com/cert',
            'HTTP_PAYPAL_AUTH_ALGO' => 'SHA256withRSA',
            'HTTP_PAYPAL_TRANSMISSION_SIG' => 'bad',
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertStatus(400);

        $this->assertEquals(Invoice::STATUS_PENDING, $invoice->fresh()->status);
    }
}
