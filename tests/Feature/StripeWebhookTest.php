<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Services\BillingService;
use Gateways\Stripe\Gateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class StripeWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        Setting::set('stripe.webhook_secret', 'whsec_test');

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');

        $product = Product::query()->create([
            'slug' => 'basic', 'name' => ['ar' => 'ب', 'en' => 'Basic'],
            'server_type' => 'none', 'active' => true,
        ]);
        $product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        $order = app(BillingService::class)->createOrder($this->client, [
            ['product_id' => $product->id, 'cycle' => 'monthly'],
        ]);
        $this->invoice = $order->invoices()->latest()->firstOrFail();
    }

    public function test_invalid_signature_is_rejected(): void
    {
        $this->post('/webhooks/stripe', ['foo' => 'bar'])->assertStatus(400);
    }

    public function test_unknown_gateway_returns_404(): void
    {
        $this->post('/webhooks/nope')->assertNotFound();
    }

    public function test_checkout_completed_pays_invoice_and_provisions(): void
    {
        $event = (object) [
            'type' => 'checkout.session.completed',
            'data' => (object) ['object' => (object) [
                'id' => 'cs_test_1',
                'payment_status' => 'paid',
                'payment_intent' => 'pi_123',
                'metadata' => ['invoice_id' => (string) $this->invoice->id, 'type' => 'payment'],
            ]],
        ];

        (new Gateway)->handleEvent($event);

        $this->assertEquals(Invoice::STATUS_PAID, $this->invoice->fresh()->status);
        $this->assertEquals('pi_123', $this->invoice->fresh()->gateway_ref);
        $this->assertEquals(Service::STATUS_ACTIVE, $this->client->services()->first()->status);
    }

    public function test_charge_refunded_marks_invoice(): void
    {
        app(BillingService::class)->markInvoicePaid($this->invoice, 'stripe', 'pi_123', []);

        $event = (object) [
            'type' => 'charge.refunded',
            'data' => (object) ['object' => (object) ['id' => 'ch_123', 'payment_intent' => 'pi_123']],
        ];

        (new Gateway)->handleEvent($event);

        $this->assertEquals(Invoice::STATUS_REFUNDED, $this->invoice->fresh()->status);
    }

    public function test_pay_aborts_when_unconfigured(): void
    {
        try {
            (new Gateway)->pay($this->invoice);
            $this->fail('Expected abort.');
        } catch (HttpException $e) {
            $this->assertEquals(422, $e->getStatusCode());
        }
    }
}
