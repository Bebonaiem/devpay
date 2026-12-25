<?php

namespace Tests\Feature;

use App\Mail\DevliopayMail;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Services\BillingService;
use Gateways\Stripe\Gateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ShopExtrasTest extends TestCase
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

    protected function makeProduct(string $slug, string $en, ?int $categoryId = null): Product
    {
        $product = Product::query()->create([
            'slug' => $slug, 'category_id' => $categoryId,
            'name' => ['ar' => $en, 'en' => $en], 'server_type' => 'none', 'active' => true,
        ]);
        $product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        return $product;
    }

    public function test_category_crud_and_shop_filter(): void
    {
        $this->actingAs($this->admin)->post(route('admin.categories.store'), [
            'trans' => ['ar' => ['name' => 'ألعاب'], 'en' => ['name' => 'Games']],
        ])->assertRedirect(route('admin.categories.index'));

        $category = Category::first();
        $this->assertEquals('Games', $category->name('en'));

        $inCat = $this->makeProduct('in-cat', 'In Cat', $category->id);
        $this->makeProduct('no-cat', 'No Cat');

        // Filter by category shows only its products.
        $html = $this->get(route('shop.index', ['category' => $category->slug]))->assertOk()->getContent();
        $this->assertStringContainsString('In Cat', $html);
        $this->assertStringNotContainsString('No Cat', $html);

        // Search filters by name.
        $html = $this->get(route('shop.index', ['q' => 'No Cat']))->assertOk()->getContent();
        $this->assertStringContainsString('No Cat', $html);
        $this->assertStringNotContainsString('In Cat', $html);

        // Product form offers the category.
        $html = $this->actingAs($this->admin)->get(route('admin.products.create'))->assertOk()->getContent();
        $this->assertStringContainsString('value="'.$category->id.'"', $html);
    }

    public function test_invoices_get_sequential_numbers(): void
    {
        $billing = app(BillingService::class);
        $product = $this->makeProduct('p1', 'P1');

        $o1 = $billing->createOrder($this->client, [['product_id' => $product->id, 'cycle' => 'monthly']]);
        $o2 = $billing->createOrder($this->client, [['product_id' => $product->id, 'cycle' => 'monthly']]);

        $n1 = $o1->invoices()->latest()->first()->number;
        $n2 = $o2->invoices()->latest()->first()->number;

        $this->assertMatchesRegularExpression('/^INV-\d{4}-\d{4}$/', $n1);
        $this->assertNotEquals($n1, $n2);
        $this->assertGreaterThan($n1, $n2);
    }

    public function test_refund_rejects_gracefully_without_configuration(): void
    {
        $billing = app(BillingService::class);
        $product = $this->makeProduct('p1', 'P1');

        $order = $billing->createOrder($this->client, [['product_id' => $product->id, 'cycle' => 'monthly']]);
        $invoice = $order->invoices()->latest()->firstOrFail();

        // Unpaid invoice cannot be refunded.
        $result = (new Gateway)->refund($invoice->fresh());
        $this->assertFalse($result['ok']);

        // Paid manually (no Stripe payment intent) → no refundable payment.
        $billing->markInvoicePaid($invoice->fresh(), 'manual', 'manual-1', []);
        $result = (new Gateway)->refund($invoice->fresh());
        $this->assertFalse($result['ok']);

        // Admin route surfaces the failure instead of crashing.
        $this->actingAs($this->admin)
            ->post(route('admin.invoices.refund', $invoice))
            ->assertRedirect()
            ->assertSessionHasErrors('invoice');
    }

    public function test_cart_survives_logout_and_login(): void
    {
        $product = $this->makeProduct('p1', 'P1');

        $this->actingAs($this->client)
            ->post(route('cart.add', $product), ['cycle' => 'monthly'])
            ->assertRedirect();

        $this->post(route('logout'))->assertRedirect();

        // Session cart is gone, DB copy remains.
        $this->assertEquals([], session('cart', []));
        $this->assertNotNull($this->client->savedCart()->first());

        $this->post(route('login'), ['email' => 'client@test.com', 'password' => 'password'])
            ->assertRedirect();

        $cart = session('cart', []);
        $this->assertCount(1, $cart);
        $this->assertEquals($product->id, $cart[0]['product_id']);
    }

    public function test_failed_payment_notifies_without_changing_invoice(): void
    {
        Mail::fake();

        $billing = app(BillingService::class);
        $product = $this->makeProduct('p1', 'P1');

        $order = $billing->createOrder($this->client, [['product_id' => $product->id, 'cycle' => 'monthly']]);
        $invoice = $order->invoices()->latest()->firstOrFail();

        $event = (object) [
            'type' => 'payment_intent.payment_failed',
            'data' => (object) ['object' => (object) [
                'id' => 'pi_failed_1',
                'metadata' => ['invoice_id' => (string) $invoice->id],
                'last_payment_error' => (object) ['message' => 'Your card was declined.'],
            ]],
        ];

        (new Gateway)->handleEvent($event);

        $this->assertEquals(Invoice::STATUS_PENDING, $invoice->fresh()->status);
        $this->assertEquals('failed', $invoice->payments()->first()->status);
        Mail::assertQueued(
            DevliopayMail::class,
            fn ($m) => $m->tag === 'FAILED'
        );
    }

    public function test_pagination_and_404_are_branded(): void
    {
        for ($i = 1; $i <= 13; $i++) {
            $this->makeProduct('bulk-'.$i, 'Bulk '.$i);
        }

        $html = $this->get(route('shop.index'))->assertOk()->getContent();
        $this->assertStringContainsString('class="pager"', $html);

        $this->get('/no-such-page')->assertNotFound();
    }
}
