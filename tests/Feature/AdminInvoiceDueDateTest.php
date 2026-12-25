<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminInvoiceDueDateTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $accountant;

    protected User $support;

    protected User $client;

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
        $this->accountant = $make('Accountant', 'acct@test.com', 'accountant');
        $this->support = $make('Support', 'support@test.com', 'support');
        $this->client = $make('Client', 'client@test.com', 'client');
    }

    protected function makeInvoice(string $status, int $dueInDays): Invoice
    {
        return Invoice::query()->create([
            'user_id' => $this->client->id, 'type' => Invoice::TYPE_ORDER,
            'status' => $status, 'subtotal' => 42.50, 'total' => 42.50, 'currency' => 'USD',
            'due_date' => now()->addDays($dueInDays),
        ]);
    }

    public function test_extend_pending_invoice_adds_days(): void
    {
        $invoice = $this->makeInvoice(Invoice::STATUS_PENDING, 3);
        $before = $invoice->due_date->copy();

        $this->actingAs($this->admin)
            ->post(route('admin.invoices.extend-due-date', $invoice), ['days' => 7])
            ->assertRedirect()
            ->assertSessionHas('status', 'Invoice due date extended by 7 day(s).');

        $this->assertEquals(7, $before->diffInDays($invoice->fresh()->due_date));
        $this->assertDatabaseHas('activity_logs', ['action' => 'invoice.due_date_extended', 'subject_id' => $invoice->id]);
    }

    public function test_extend_overdue_invoice_bases_from_today_and_reopens_status(): void
    {
        $invoice = $this->makeInvoice(Invoice::STATUS_OVERDUE, -2);

        $this->actingAs($this->accountant)
            ->post(route('admin.invoices.extend-due-date', $invoice), ['days' => 7])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $fresh = $invoice->fresh();
        $this->assertEquals(Invoice::STATUS_PENDING, $fresh->status);
        $this->assertTrue($fresh->due_date->between(now()->addDays(6), now()->addDays(8)));
    }

    public function test_paid_invoice_cannot_be_extended(): void
    {
        $invoice = $this->makeInvoice(Invoice::STATUS_PAID, 3);
        $before = $invoice->due_date->copy();

        $this->actingAs($this->admin)
            ->post(route('admin.invoices.extend-due-date', $invoice), ['days' => 7])
            ->assertSessionHasErrors('invoice');

        $this->assertTrue($before->equalTo($invoice->fresh()->due_date));
    }

    public function test_validation_and_support_denial(): void
    {
        $invoice = $this->makeInvoice(Invoice::STATUS_PENDING, 3);

        $this->actingAs($this->admin)
            ->post(route('admin.invoices.extend-due-date', $invoice), ['days' => 0])
            ->assertSessionHasErrors('days');

        $this->actingAs($this->support)
            ->post(route('admin.invoices.extend-due-date', $invoice), ['days' => 7])
            ->assertForbidden();
    }
}
