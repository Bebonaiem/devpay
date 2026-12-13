<?php

namespace Gateways\Manual;

use App\Contracts\PaymentGateway;
use App\Models\Invoice;
use App\Models\User;
use App\Traits\InstanceConfigurable;
use Illuminate\Http\Request;

/**
 * Manual payments (Vodafone Cash, bank transfer, ...): the customer follows
 * the configured instructions and pays off-site; staff approves the invoice
 * from the admin panel (Mark paid) or rejects it (Cancel).
 */
class Gateway implements PaymentGateway
{
    use InstanceConfigurable;

    protected string $cfgKind = 'gateway';

    public function slug(): string
    {
        return 'manual';
    }

    public static function instructions(): string
    {
        return (new self)->instructionsText();
    }

    public static function accountDetails(): string
    {
        return (new self)->accountDetailsText();
    }

    public static function contact(): string
    {
        return (new self)->contactText();
    }

    public function instructionsText(): string
    {
        return (string) $this->cfg('instructions', '');
    }

    public function accountDetailsText(): string
    {
        return (string) $this->cfg('account_details', '');
    }

    public function contactText(): string
    {
        return (string) $this->cfg('contact', '');
    }

    public function pay(Invoice $invoice): string
    {
        // Refuse to send customers to a dead end: instructions and
        // account details must be configured first (Admin → Gateways).
        abort_if(
            trim($this->instructionsText()) === '' && trim($this->accountDetailsText()) === '',
            422,
            __('Manual payments are not configured yet. Please choose another payment method or contact support.')
        );

        $invoice->update(['gateway' => 'manual', 'gateway_ref' => 'manual-'.$invoice->id]);

        // No off-site redirect: the invoice page itself shows the instructions.
        return route('invoices.show', $invoice);
    }

    public function handleWebhook(Request $request): bool
    {
        abort(404);
    }

    public function verifyCheckoutSession(string $sessionId, ?int $expectedInvoiceId = null): array
    {
        return ['ok' => false, 'message' => 'Manual payments are confirmed by staff in the admin panel.'];
    }

    public function refund(Invoice $invoice): array
    {
        return ['ok' => false, 'message' => 'Manual payments are refunded off-site; then mark the invoice refunded in the panel.'];
    }

    public function testConnection(): array
    {
        return ['ok' => true, 'message' => 'Manual payments need no connection.'];
    }

    public function supportsBillingAgreements(): bool
    {
        return false;
    }

    public function createBillingAgreement(User $user): string
    {
        abort(422, 'Manual payments do not support saved cards.');
    }

    public function charge(Invoice $invoice, User $user): bool
    {
        return false;
    }
}
