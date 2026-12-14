<?php

namespace Tests\Feature;

use App\Mail\DevliopayMail;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminSupportActionsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $support;

    protected User $accountant;

    protected User $client;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'support', 'accountant', 'client'] as $role) {
            Role::findOrCreate($role);
        }

        $make = function (string $name, string $email, string $role) {
            $user = User::query()->create([
                'name' => $name, 'email' => $email, 'password' => 'password',
                'email_verified_at' => now(),
            ]);
            $user->assignRole($role);

            return $user;
        };

        $this->admin = $make('Admin', 'admin@test.com', 'admin');
        $this->support = $make('Support', 'support@test.com', 'support');
        $this->accountant = $make('Accountant', 'acct@test.com', 'accountant');
        $this->client = $make('Client', 'client@test.com', 'client');

        $this->product = Product::query()->create([
            'slug' => 'support-plan', 'name' => ['en' => 'Support Plan'],
            'server_type' => 'none', 'active' => true,
        ]);
        $this->product->prices()->create(['cycle' => 'monthly', 'price' => 100]);
    }

    protected function makeService(array $attrs = []): Service
    {
        return Service::query()->create(array_merge([
            'user_id' => $this->client->id,
            'product_id' => $this->product->id,
            'cycle' => 'monthly', 'status' => Service::STATUS_ACTIVE,
            'server_type' => 'none', 'expires_at' => now()->addDays(10),
        ], $attrs));
    }

    protected function makeInvoice(string $status): Invoice
    {
        return Invoice::query()->create([
            'user_id' => $this->client->id, 'type' => Invoice::TYPE_ORDER,
            'status' => $status, 'subtotal' => 42.50, 'total' => 42.50, 'currency' => 'USD',
            'due_date' => now()->addDay(),
        ]);
    }

    public function test_extend_adds_days_on_top_of_future_expiry(): void
    {
        $service = $this->makeService();
        $before = $service->expires_at->copy();

        $this->actingAs($this->admin)
            ->post(route('admin.services.extend', $service), ['days' => 30])
            ->assertRedirect()
            ->assertSessionHas('status', 'Service extended by 30 day(s).');

        $this->assertEquals(30, $before->diffInDays($service->fresh()->expires_at));
        $this->assertDatabaseHas('activity_logs', ['action' => 'service.extended', 'subject_id' => $service->id]);
    }

    public function test_extend_expired_service_bases_from_now(): void
    {
        $service = $this->makeService([
            'status' => Service::STATUS_SUSPENDED,
            'expires_at' => now()->subDays(2),
            'suspended_at' => now()->subDays(2),
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.services.extend', $service), ['days' => 7])
            ->assertRedirect();

        $fresh = $service->fresh();
        $this->assertTrue($fresh->expires_at->between(now()->addDays(6), now()->addDays(8)));
    }

    public function test_extend_validation_and_terminated_guard(): void
    {
        $service = $this->makeService();

        $this->actingAs($this->admin)
            ->post(route('admin.services.extend', $service), ['days' => 0])
            ->assertSessionHasErrors('days');

        $terminated = $this->makeService(['status' => Service::STATUS_TERMINATED]);

        $this->actingAs($this->admin)
            ->post(route('admin.services.extend', $terminated), ['days' => 30])
            ->assertSessionHasErrors('service');
    }

    public function test_support_cannot_extend_service(): void
    {
        $service = $this->makeService();
        $before = $service->expires_at->copy();

        $this->actingAs($this->support)
            ->post(route('admin.services.extend', $service), ['days' => 30])
            ->assertForbidden();

        $this->assertTrue($before->equalTo($service->fresh()->expires_at));
    }

    public function test_admin_resends_paid_invoice_receipt(): void
    {
        Mail::fake();
        $invoice = $this->makeInvoice(Invoice::STATUS_PAID);

        $this->actingAs($this->admin)
            ->post(route('admin.invoices.resend-email', $invoice))
            ->assertRedirect()
            ->assertSessionHas('status', 'Invoice email resent.');

        Mail::assertQueued(
            DevliopayMail::class,
            fn ($m) => $m->tag === 'RECEIPT' && $m->hasTo('client@test.com')
        );
    }

    public function test_accountant_resends_pending_invoice_notice(): void
    {
        Mail::fake();
        $invoice = $this->makeInvoice(Invoice::STATUS_PENDING);

        $this->actingAs($this->accountant)
            ->post(route('admin.invoices.resend-email', $invoice))
            ->assertRedirect()
            ->assertSessionHas('status', 'Invoice email resent.');

        Mail::assertQueued(
            DevliopayMail::class,
            fn ($m) => $m->tag === 'INVOICE' && $m->hasTo('client@test.com')
        );
    }

    public function test_refunded_invoice_cannot_be_resent_and_support_is_denied(): void
    {
        $invoice = $this->makeInvoice(Invoice::STATUS_REFUNDED);

        $this->actingAs($this->admin)
            ->post(route('admin.invoices.resend-email', $invoice))
            ->assertSessionHasErrors('invoice');

        $this->actingAs($this->support)
            ->post(route('admin.invoices.resend-email', $this->makeInvoice(Invoice::STATUS_PAID)))
            ->assertForbidden();
    }
}
