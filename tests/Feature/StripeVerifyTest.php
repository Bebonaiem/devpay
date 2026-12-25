<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Services\BillingService;
use Gateways\Stripe\Gateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StripeVerifyTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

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

    public function test_verify_without_key_fails_gracefully(): void
    {
        $result = (new Gateway)->verifyCheckoutSession('cs_test_123');

        $this->assertFalse($result['ok']);
    }

    public function test_success_page_survives_failed_verification(): void
    {
        $response = $this->actingAs($this->client)
            ->get(route('checkout.success', $this->invoice).'?session_id=cs_test_123');

        $response->assertOk();
        // Invoice still payable, warning shown, no crash.
        $this->assertEquals(Invoice::STATUS_PENDING, $this->invoice->fresh()->status);
    }

    public function test_success_page_without_session_id(): void
    {
        $this->actingAs($this->client)
            ->get(route('checkout.success', $this->invoice))
            ->assertOk();
    }
}
