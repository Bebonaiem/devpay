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
     * Return false for a transient failure the provider should retry.
     */
    public function handleWebhook(Request $request): bool;

    /**
     * Fallback verification used on the checkout success-return page
     * when the webhook has not arrived yet.
     *
     * @return array{ok: bool, message: string}
     */
    public function verifyCheckoutSession(string $sessionId, ?int $expectedInvoiceId = null): array;

    /**
     * Refund a paid invoice through the provider (full amount).
     *
     * @return array{ok: bool, message: string}
     */
    public function refund(Invoice $invoice): array;

    /**
     * Verify stored credentials/connectivity (Admin → Gateways → Test).
     *
     * @return array{ok: bool, message: string}
     */
    public function testConnection(): array;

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

    /**
     * Bind this driver instance to a configured instance row
     * (multi-instance support; null = the default/global config).
     *
     * @param  array<string, mixed>|null  $settings
     */
    public function setInstanceConfig(?array $settings, ?int $instanceId = null): void;

    public function instanceId(): ?int;
}
