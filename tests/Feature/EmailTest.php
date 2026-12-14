<?php

namespace Tests\Feature;

use App\Mail\DevliopayMail;
use App\Models\Product;
use App\Models\Referral;
use App\Models\Ticket;
use App\Models\User;
use App\Services\BillingService;
use App\Services\Invoice\InvoicePdfService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'client'] as $role) {
            Role::findOrCreate($role);
        }
    }

    protected function makeClient(array $attrs = []): User
    {
        $user = User::query()->create(array_merge([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
        ], $attrs));
        $user->assignRole('client');

        return $user;
    }

    protected function makeProduct(): Product
    {
        $product = Product::query()->create([
            'slug' => 'basic', 'name' => ['ar' => 'ب', 'en' => 'Basic'],
            'server_type' => 'none', 'active' => true,
        ]);
        $product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        return $product;
    }

    public function test_register_sends_verification_code(): void
    {
        Mail::fake();

        $this->post(route('register'), [
            'first_name' => 'New', 'last_name' => 'Guy', 'email' => 'new@test.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect(route('verification.notice', ['email' => 'new@test.com']));

        $this->assertGuest();

        Mail::assertQueued(
            DevliopayMail::class, fn ($m) => $m->hasTo('new@test.com') && $m->tag === 'VERIFY');
    }

    public function test_invoice_paid_sends_receipt(): void
    {
        Mail::fake();
        $client = $this->makeClient();
        $billing = app(BillingService::class);

        $order = $billing->createOrder($client, [
            ['product_id' => $this->makeProduct()->id, 'cycle' => 'monthly'],
        ]);
        // Order creation emails the invoice (link only, no PDF render);
        // payment emails the receipt with the PDF attached.
        Mail::assertQueued(
            DevliopayMail::class,
            fn ($m) => $m->tag === 'INVOICE' && $m->hasTo('client@test.com')
                && count($m->attachments) === 0
        );

        $billing->markInvoicePaid($order->invoices()->latest()->firstOrFail(), 'manual', 'tx', []);

        Mail::assertQueued(
            DevliopayMail::class, fn ($m) => $m->tag === 'RECEIPT');
    }

    public function test_invoice_paid_email_attaches_pdf_receipt(): void
    {
        Mail::fake();
        $client = $this->makeClient();
        $billing = app(BillingService::class);

        $order = $billing->createOrder($client, [
            ['product_id' => $this->makeProduct()->id, 'cycle' => 'monthly'],
        ]);
        $invoice = $order->invoices()->latest()->firstOrFail();
        $billing->markInvoicePaid($invoice, 'manual', 'tx-pdf', []);

        Mail::assertQueued(DevliopayMail::class, function ($m) use ($invoice) {
            if ($m->tag !== 'RECEIPT' || count($m->attachments) !== 1) {
                return false;
            }

            $attachment = $m->attachments[0];

            return ($attachment['options']['as'] ?? null) === 'invoice-'.$invoice->displayNumber().'.pdf'
                && ($attachment['options']['mime'] ?? null) === 'application/pdf'
                && str_starts_with((string) file_get_contents($attachment['file']), '%PDF');
        });
    }

    public function test_invoice_pdf_service_renders_arabic_invoice(): void
    {
        $client = $this->makeClient();
        $billing = app(BillingService::class);
        $order = $billing->createOrder($client, [
            ['product_id' => $this->makeProduct()->id, 'cycle' => 'monthly'],
        ]);
        $invoice = $order->invoices()->latest()->firstOrFail();

        app()->setLocale('ar');
        $bytes = app(InvoicePdfService::class)->render($invoice);

        $this->assertStringStartsWith('%PDF', $bytes);
    }

    public function test_pdf_attachment_survives_queue_serialization(): void
    {
        $mail = new DevliopayMail(subjectLine: 'x', title: 'x');
        $mail->attachPdf('%PDF-fake-binary-content', 'invoice.pdf');
        $path = $mail->attachments[0]['file'];

        try {
            // Queued mailables must serialize to a JSON-safe payload:
            // binary bytes in properties break queue encoding.
            $serialized = serialize($mail);
            $this->assertNotFalse(json_encode($serialized));

            $restored = unserialize($serialized);
            $this->assertCount(1, $restored->attachments);
        } finally {
            @unlink($path);
        }
    }

    public function test_wallet_topup_and_referral_send_emails(): void
    {
        Mail::fake();
        $billing = app(BillingService::class);

        $referrer = $this->makeClient(['name' => 'Ref', 'email' => 'ref@test.com', 'referral_code' => 'REF12345']);
        $client = $this->makeClient(['email' => 'referred@test.com', 'referred_by' => $referrer->id]);
        Referral::query()->create(['referrer_id' => $referrer->id, 'referred_id' => $client->id]);

        $topup = $billing->createWalletTopupInvoice($client, 50);
        $billing->markInvoicePaid($topup, 'manual', 'tx', []);
        Mail::assertQueued(
            DevliopayMail::class, fn ($m) => $m->tag === 'WALLET');

        $order = $billing->createOrder($client, [
            ['product_id' => $this->makeProduct()->id, 'cycle' => 'monthly'],
        ]);
        $billing->markInvoicePaid($order->invoices()->latest()->firstOrFail(), 'manual', 'tx2', []);
        Mail::assertQueued(
            DevliopayMail::class, fn ($m) => $m->tag === 'REFERRAL');
    }

    public function test_ticket_events_send_emails(): void
    {
        Mail::fake();

        $admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $admin->assignRole('admin');

        $client = $this->makeClient();

        $this->actingAs($client)->post(route('tickets.store'), [
            'subject' => 'Help', 'priority' => 'high', 'message' => 'Down!',
        ])->assertRedirect();

        Mail::assertQueued(
            DevliopayMail::class, fn ($m) => $m->tag === 'SUPPORT' && $m->hasTo('client@test.com'));
        Mail::assertQueued(
            DevliopayMail::class, fn ($m) => $m->hasTo('admin@test.com'));

        $this->actingAs($admin)->post(route('admin.tickets.reply', Ticket::first()), [
            'message' => 'On it.',
        ])->assertRedirect();

        Mail::assertQueued(
            DevliopayMail::class, fn ($m) => $m->hasTo('client@test.com'));
    }

    public function test_admin_can_send_test_email(): void
    {
        Mail::fake();

        $admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $admin->assignRole('admin');

        $this->actingAs($admin)->post(route('admin.settings.test-mail'), [
            'email' => 'me@example.com',
        ])->assertRedirect();

        Mail::assertQueued(
            DevliopayMail::class, fn ($m) => $m->tag === 'TEST' && $m->hasTo('me@example.com'));
    }

    public function test_branded_layout_renders(): void
    {
        $mail = new DevliopayMail(
            subjectLine: 'Test', title: 'Hello', greeting: 'Hi,',
            lines: ['Body line'],
            rows: [['Total', '<strong>100 USD</strong>']],
            actionUrl: 'http://localhost:8000/test',
            actionLabel: 'Click me',
            tag: 'TEST',
            mailLocale: 'ar',
        );

        $html = $mail->render();

        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString('Click me', $html);
        $this->assertStringContainsString('100 USD', $html);
    }

    public function test_password_reset_link_is_emailed(): void
    {
        Notification::fake();
        $this->makeClient();

        $this->post(route('password.email'), ['email' => 'client@test.com'])
            ->assertRedirect();

        Notification::assertSentTo(
            User::where('email', 'client@test.com')->first(),
            ResetPassword::class
        );
    }
}
