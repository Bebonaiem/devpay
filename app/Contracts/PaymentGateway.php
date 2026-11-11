<?php

namespace App\Contracts;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Contract every payment gateway folder must implement.
 *
 * A gateway lives in gateways/{Slug}/ with a config.json file and a
 * Gateway.php class implementing this interface. It is auto-discovered
 * by App\Services\GatewayManager — no core code changes needed.
 */
interface PaymentGateway
{
    /**
     * Machine name, e.g. "stripe".
     */
    public function slug(): string;

    /**
     * Start a payment. Returns a redirect URL (e.g. Stripe Checkout).
     */
    public function pay(Invoice $invoice): string;

    /**
     * Handle the provider webhook. Must verify the signature and,
     * on success, mark the invoice paid via BillingService.
     */
    public function handleWebhook(Request $request): void;

    /**
     * Whether this gateway can store a card for automatic renewals.
     */
    public function supportsBillingAgreements(): bool;

    /**
     * URL where the customer saves their card (Setup / Checkout setup mode).
     */
    public function createBillingAgreement(User $user): string;

    /**
     * Charge a saved card off-session for a renewal invoice.
     */
    public function charge(Invoice $invoice, User $user): bool;
}
