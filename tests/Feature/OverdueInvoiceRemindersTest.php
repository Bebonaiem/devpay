<?php

namespace Tests\Feature;

use App\Mail\DevliopayMail;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OverdueInvoiceRemindersTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');

        Mail::fake();
    }

    protected function makeInvoice(string $status, int $dueInDays, ?array $meta = null): Invoice
    {
        return Invoice::query()->create([
            'user_id' => $this->client->id, 'type' => Invoice::TYPE_ORDER,
            'status' => $status, 'subtotal' => 42.50, 'total' => 42.50, 'currency' => 'USD',
            'due_date' => today()->addDays($dueInDays), 'meta' => $meta,
        ]);
    }

    protected function overdueMailCount(): int
    {
        return EmailLog::query()->where('event', 'invoice.overdue')->count();
    }

    public function test_legacy_overdue_invoice_gets_repeat_reminder_then_cadence_applies(): void
    {
        $invoice = $this->makeInvoice(Invoice::STATUS_OVERDUE, -10);

        $this->artisan('billing:renew')->assertSuccessful();

        $this->assertEquals(1, $this->overdueMailCount());
        Mail::assertQueued(DevliopayMail::class);

        $fresh = $invoice->fresh();
        $this->assertEquals(today()->toDateString(), $fresh->meta['overdue_reminded_at'] ?? null);
        $this->assertEquals(1, $fresh->meta['overdue_reminder_count'] ?? null);

        // Same-day re-run must not nag again.
        $this->artisan('billing:renew')->assertSuccessful();
        $this->assertEquals(1, $this->overdueMailCount());

        // Once the cadence lapses, the next run reminds again and bumps the count.
        $meta = $fresh->meta;
        $meta['overdue_reminded_at'] = today()->subDays(8)->toDateString();
        $invoice->update(['meta' => $meta]);

        $this->artisan('billing:renew')->assertSuccessful();
        $this->assertEquals(2, $this->overdueMailCount());
        $this->assertEquals(2, $invoice->fresh()->meta['overdue_reminder_count'] ?? null);
    }

    public function test_recently_overdue_invoice_without_stamp_is_not_reminded_yet(): void
    {
        $this->makeInvoice(Invoice::STATUS_OVERDUE, -2);

        $this->artisan('billing:renew')->assertSuccessful();

        $this->assertEquals(0, $this->overdueMailCount());
    }

    public function test_newly_overdue_invoice_is_stamped_on_transition_and_not_double_reminded(): void
    {
        $invoice = $this->makeInvoice(Invoice::STATUS_PENDING, -1);

        $this->artisan('billing:renew')->assertSuccessful();

        $this->assertEquals(Invoice::STATUS_OVERDUE, $invoice->fresh()->status);
        $this->assertEquals(1, $this->overdueMailCount());
        $this->assertEquals(1, $invoice->fresh()->meta['overdue_reminder_count'] ?? null);

        $this->artisan('billing:renew')->assertSuccessful();
        $this->assertEquals(1, $this->overdueMailCount());
    }

    public function test_paid_invoices_are_never_reminded(): void
    {
        $this->makeInvoice(Invoice::STATUS_PAID, -30);

        $this->artisan('billing:renew')->assertSuccessful();

        $this->assertEquals(0, $this->overdueMailCount());
    }
}
