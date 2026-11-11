<?php

namespace Gateways\Manual;

use App\Contracts\PaymentGateway;
use App\Models\Invoice;
use App\Models\User;
use App\Services\GatewayManager;
use Illuminate\Http\Request;

/**
 * Manual payments (Vodafone Cash, bank transfer, ...): the customer follows
 * the configured instructions and pays off-site; staff approves the invoice
 * from the admin panel (Mark paid) or rejects it (Cancel).
 */
class Gateway implements PaymentGateway
{
    public function slug(): string
    {
        return 'manual';
    }

    public static function instructions(): string
    {
        return (string) GatewayManager::config('manual', 'instructions', '');
    }

    public static function accountDetails(): string
    {
        return (string) GatewayManager::config('manual', 'account_details', '');
    }

    public static function contact(): string
    {
        return (string) GatewayManager::config('manual', 'contact', '');
    }

    public function pay(Invoice $invoice): string
    {
        $invoice->update(['gateway' => 'manual', 'gateway_ref' => 'manual-'.$invoice->id]);

        // No off-site redirect: the invoice page itself shows the instructions.
        return route('invoices.show', $invoice);
    }

    public function handleWebhook(Request $request): void
    {
        abort(404);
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
