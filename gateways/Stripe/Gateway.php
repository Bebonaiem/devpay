<?php

namespace Gateways\Stripe;

use App\Contracts\PaymentGateway;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SavedPaymentMethod;
use App\Models\Setting;
use App\Models\User;
use App\Services\BillingService;
use App\Services\GatewayManager;
use App\Services\NotificationService;
use App\Traits\InstanceConfigurable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient;
use Stripe\StripeObject;
use Stripe\Webhook;

/**
 * Stripe gateway: Checkout (one-time) + saved cards for auto-renewal.
 * Drop-in folder — auto-discovered by GatewayManager.
 */
class Gateway implements PaymentGateway
{
    use InstanceConfigurable;

    protected string $cfgKind = 'gateway';

    /**
     * Restricted key (rk_...) — per Stripe docs, restricted keys are
     * drop-in replacements for secret keys, so only rk_ is accepted.
     */
    protected function apiKey(): ?string
    {
        return $this->cfg('restricted_key');
    }

    protected function client(): StripeClient
    {
        $key = $this->apiKey();

        abort_if(! $key, 422, 'Stripe is not configured.');

        return new StripeClient($key);
    }

    public static function webhookUrl(?int $instanceId = null): string
    {
        return route('webhooks.handle', ['gateway' => 'stripe', ...($instanceId ? ['instance' => $instanceId] : [])]);
    }

    /** @var array<int, string> */
    public static function requiredEvents(): array
    {
        return ['checkout.session.completed', 'payment_intent.payment_failed', 'charge.refunded'];
    }

    /**
     * Verify the restricted key works and carries the permissions we need.
     * Listing webhook endpoints proves both at once.
     *
     * @return array{ok: bool, message: string}
     */
    public function testConnection(): array
    {
        if (! $this->apiKey()) {
            return ['ok' => false, 'message' => 'No restricted key saved yet.'];
        }

        try {
            $this->client()->webhookEndpoints->all(['limit' => 1]);

            $key = (string) $this->apiKey();
            $mode = str_starts_with($key, 'rk_live_') || str_starts_with($key, 'sk_live_') ? 'live' : 'test';

            return ['ok' => true, 'message' => 'Connected. Key is valid (mode: '.$mode.').'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Stripe error: '.$e->getMessage()];
        }
    }

    /**
     * Stripe only returns an endpoint secret at creation time, so
     * "auto-generate" = delete any stale endpoint for our URL, then create
     * a fresh one and store its id + secret automatically.
     *
     * Stripe rejects non-public URLs at creation, so on localhost we stop
     * early with instructions instead of a raw API error.
     *
     * @return array{ok: bool, message: string}
     */
    public function autoConfigureWebhook(): array
    {
        if (! $this->apiKey()) {
            return ['ok' => false, 'message' => 'Save a restricted key first.'];
        }

        $url = self::webhookUrl($this->instanceId);
        $host = (string) parse_url($url, PHP_URL_HOST);

        if (in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || ! str_starts_with($url, 'https://')) {
            return ['ok' => false, 'message' => __('Auto-create needs a public HTTPS URL, but the app URL is local (:url) so Stripe refuses it. For local testing run: :cmd — payments still complete through success-page verification.', [
                'url' => $url,
                'cmd' => 'stripe listen --forward-to '.$url.' --events checkout.session.completed,charge.refunded',
            ])];
        }

        try {
            $client = $this->client();

            foreach ($client->webhookEndpoints->all(['limit' => 100]) as $existing) {
                if (($existing->url ?? null) === $url) {
                    $client->webhookEndpoints->delete($existing->id);
                }
            }

            $endpoint = $client->webhookEndpoints->create([
                'url' => $url,
                'enabled_events' => self::requiredEvents(),
                'description' => config('app.name').' billing webhooks (auto-created)',
            ]);

            $this->setCfg('webhook_endpoint_id', $endpoint->id);
            $this->setCfg('webhook_secret', $endpoint->secret);
            Setting::flushCache();

            return ['ok' => true, 'message' => 'Webhook created ('.$endpoint->id.') and secret stored automatically.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Stripe error: '.$e->getMessage()];
        }
    }

    /** @return array{endpoint_id: string|null, secret_set: bool} */
    public function webhookStatus(): array
    {
        return [
            'endpoint_id' => $this->cfg('webhook_endpoint_id'),
            'secret_set' => (bool) $this->cfg('webhook_secret'),
        ];
    }

    /**
     * Refund a paid invoice through Stripe (full amount).
     * Requires the Refunds: Write permission on the restricted key.
     *
     * @return array{ok: bool, message: string}
     */
    public function refund(Invoice $invoice): array
    {
        if ($invoice->status !== Invoice::STATUS_PAID) {
            return ['ok' => false, 'message' => 'Only paid invoices can be refunded.'];
        }

        if (! $this->apiKey()) {
            return ['ok' => false, 'message' => 'Stripe is not configured.'];
        }

        $payment = $invoice->payments()
            ->where('gateway', 'stripe')->where('status', 'succeeded')
            ->latest()->first();

        if (! $payment || ! str_starts_with((string) $payment->txn_id, 'pi_')) {
            return ['ok' => false, 'message' => 'No refundable Stripe payment found for this invoice.'];
        }

        try {
            $refund = $this->client()->refunds->create(['payment_intent' => $payment->txn_id]);

            app(BillingService::class)->applyRefund($invoice);

            return ['ok' => true, 'message' => 'Refunded via Stripe ('.$refund->id.').'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Stripe error: '.$e->getMessage()];
        }
    }

    /**
     * Fallback fulfillment: verify a Checkout Session directly with Stripe
     * and mark its invoice paid. Used on the success-return page so payment
     * completes even when webhooks can't reach the app (localhost, delays).
     * Idempotent — safe to call alongside the webhook handler.
     *
     * @return array{ok: bool, message: string}
     */
    public function verifyCheckoutSession(string $sessionId, ?int $expectedInvoiceId = null): array
    {
        if (! $this->apiKey()) {
            return ['ok' => false, 'message' => 'Stripe is not configured.'];
        }

        try {
            $session = $this->client()->checkout->sessions->retrieve($sessionId);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Stripe error: '.$e->getMessage()];
        }

        $meta = self::metadataArray($session->metadata ?? null);

        if (($session->payment_status ?? null) !== 'paid') {
            return ['ok' => false, 'message' => 'Session is not paid yet ('.($session->payment_status ?? 'unknown').').'];
        }

        if (! isset($meta['invoice_id'])) {
            return ['ok' => false, 'message' => 'Session has no invoice attached.'];
        }

        $invoice = Invoice::query()->find((int) $meta['invoice_id']);

        if (! $invoice) {
            return ['ok' => false, 'message' => 'Invoice not found.'];
        }

        if ($expectedInvoiceId !== null && (int) $invoice->id !== $expectedInvoiceId) {
            return ['ok' => false, 'message' => 'Session does not belong to this invoice.'];
        }

        if (! $this->sessionAmountMatches($session, $invoice)) {
            return ['ok' => false, 'message' => 'Session amount does not match the invoice total.'];
        }

        if (! $invoice->isPayable()) {
            return ['ok' => true, 'message' => 'Invoice is already paid.'];
        }

        app(BillingService::class)->markInvoicePaid(
            $invoice, 'stripe', (string) ($session->payment_intent ?? $session->id), (array) $session
        );

        return ['ok' => true, 'message' => 'Payment verified and invoice marked as paid.'];
    }

    /**
     * Fallback for saved-card setup: verify a setup Checkout Session on
     * the success return (same pattern as verifyCheckoutSession for
     * payments) so the card is stored even if the webhook is delayed
     * or cannot reach this server.
     *
     * @return array{ok: bool, message: string}
     */
    public function verifySetupSession(string $sessionId, User $expectedUser): array
    {
        if (! $this->apiKey()) {
            return ['ok' => false, 'message' => 'Stripe is not configured.'];
        }

        try {
            $session = $this->client()->checkout->sessions->retrieve($sessionId);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Stripe error: '.$e->getMessage()];
        }

        $meta = self::metadataArray($session->metadata ?? null);

        if (($meta['type'] ?? null) !== 'setup' || (int) ($meta['user_id'] ?? 0) !== $expectedUser->id) {
            return ['ok' => false, 'message' => 'Session does not belong to this account.'];
        }

        if (($session->status ?? null) !== 'complete' || empty($session->setup_intent)) {
            return ['ok' => false, 'message' => 'Card setup is not complete yet.'];
        }

        $this->storeSetupCard($session, $expectedUser->id);

        return ['ok' => true, 'message' => 'Card saved.'];
    }

    /**
     * Normalize Stripe metadata to a plain array. Real Stripe objects are
     * StripeObject instances — a plain (array) cast yields mangled
     * protected-property keys, so toArray() is required.
     *
     * @return array<string, mixed>
     */
    protected static function metadataArray(mixed $metadata): array
    {
        if ($metadata instanceof StripeObject) {
            return $metadata->toArray();
        }

        return is_array($metadata) ? $metadata : (array) $metadata;
    }

    protected function sessionAmountMatches(object $session, Invoice $invoice): bool
    {
        $currency = strtolower((string) ($session->currency ?? ''));
        $expectedCurrency = strtolower((string) $invoice->currency);

        if ($currency !== '' && $currency !== $expectedCurrency) {
            return false;
        }

        if (! isset($session->amount_total)) {
            return true;
        }

        $expectedUnits = Currency::gatewayUnits((float) $invoice->total, (string) $invoice->currency);

        return (int) $session->amount_total === $expectedUnits;
    }

    public function slug(): string
    {
        return 'stripe';
    }

    public function pay(Invoice $invoice): string
    {
        $invoice->loadMissing('user');

        $currency = strtolower($invoice->currency);
        $units = Currency::gatewayUnits((float) $invoice->total, $invoice->currency);

        abort_unless(preg_match('/^[a-z]{3}$/', $currency) === 1, 422, 'Invoice currency is not a valid ISO code.');
        abort_if($units <= 0, 422, 'Invoice total is too small to charge.');

        try {
            $session = $this->client()->checkout->sessions->create(
                [
                    'mode' => 'payment',
                    'customer_email' => $invoice->user->email,
                    'line_items' => [[
                        'price_data' => [
                            'currency' => $currency,
                            'unit_amount' => $units,
                            'product_data' => ['name' => config('app.name')." Invoice #{$invoice->id}"],
                        ],
                        'quantity' => 1,
                    ]],
                    'metadata' => [
                        'invoice_id' => (string) $invoice->id,
                        'type' => 'payment',
                    ],
                    'success_url' => route('checkout.success', ['invoice' => $invoice->id]).'?session_id={CHECKOUT_SESSION_ID}',
                    'cancel_url' => route('invoices.show', $invoice->id),
                ],
                ['idempotency_key' => 'invoice-pay-'.$invoice->id.'-'.$units.$currency]
            );
        } catch (InvalidRequestException $e) {
            abort(422, 'Stripe rejected this payment ('.$e->getMessage().'). The invoice currency may be unsupported by Stripe.');
        }

        $invoice->update(['gateway' => 'stripe', 'gateway_ref' => $session->id]);

        return $session->url;
    }

    public function handleWebhook(Request $request): bool
    {
        $secret = $this->cfg('webhook_secret');

        abort_if(! $secret, 400, 'Invalid signature.');

        $this->handleEvent($this->parseEvent(
            $request->getContent(),
            (string) $request->header('Stripe-Signature'),
            (string) $secret
        ));

        return true;
    }

    /**
     * Verify the signature and decode the event. Separated for testability.
     */
    protected function parseEvent(string $payload, string $signature, string $secret): object
    {
        try {
            return Webhook::constructEvent($payload, $signature, $secret);
        } catch (\Throwable $e) {
            abort(400, 'Invalid signature.');
        }
    }

    /**
     * Dispatch a verified Stripe event. Separated for testability.
     */
    public function handleEvent(object $event): void
    {
        $billing = app(BillingService::class);

        match ($event->type) {
            'checkout.session.completed' => $this->onCheckoutCompleted($event->data->object, $billing),
            'payment_intent.payment_failed' => $this->onPaymentFailed($event->data->object),
            'charge.refunded' => $this->onRefunded($event->data->object),
            default => null,
        };
    }

    protected function onCheckoutCompleted(object $session, BillingService $billing): void
    {
        $meta = self::metadataArray($session->metadata ?? null);

        // Saved-card flow
        if (($meta['type'] ?? null) === 'setup' && isset($meta['user_id'])) {
            $this->storeSetupCard($session, (int) $meta['user_id']);

            return;
        }

        if (($session->payment_status ?? null) !== 'paid') {
            return;
        }

        if (! isset($meta['invoice_id'])) {
            return;
        }

        $invoice = Invoice::query()->find((int) $meta['invoice_id']);

        if (! $invoice || ! $invoice->isPayable()) {
            return;
        }

        if (! $this->sessionAmountMatches($session, $invoice)) {
            return;
        }

        $txn = $session->payment_intent ?? $session->id;

        $billing->markInvoicePaid($invoice, 'stripe', (string) $txn, self::metadataArray($session));
    }

    protected function storeSetupCard(object $session, int $userId): void
    {
        $user = User::query()->find($userId);

        if (! $user) {
            return;
        }

        $setupIntent = $this->client()->setupIntents->retrieve($session->setup_intent);

        // Setup sessions created without an explicit customer may leave
        // session->customer empty; the SetupIntent carries the customer
        // Stripe created for the saved payment method.
        $customerId = $session->customer ?? $setupIntent->customer ?? null;

        if ($customerId instanceof StripeObject) {
            $customerId = $customerId->id;
        }

        $paymentMethod = $setupIntent->payment_method;
        $card = $paymentMethod instanceof StripeObject ? $paymentMethod->card : null;
        if ($paymentMethod instanceof StripeObject) {
            $paymentMethod = $paymentMethod->id;
        }

        if (! $paymentMethod) {
            return;
        }

        // Display details (brand/last4/expiry) come from the payment
        // method itself; a lookup failure just leaves the row plainly
        // labelled.
        if ($card === null) {
            try {
                $card = $this->client()->paymentMethods->retrieve($paymentMethod)->card ?? null;
            } catch (\Throwable) {
                $card = null;
            }
        }

        // Never overwrite a known customer with null.
        if ($customerId) {
            $user->forceFill(['stripe_customer_id' => $customerId])->save();
        }

        $existing = $user->savedPaymentMethods()
            ->where('gateway', 'stripe')
            ->where('gateway_pm_id', $paymentMethod)
            ->first();

        $hasDefault = $user->savedPaymentMethods()->where('is_default', true)->exists();

        $method = $existing ?? new SavedPaymentMethod([
            'user_id' => $user->id,
            'gateway' => 'stripe',
            'gateway_pm_id' => $paymentMethod,
        ]);
        $method->forceFill([
            'brand' => $card->brand ?? null,
            'last4' => $card->last4 ?? null,
            'exp_month' => $card->exp_month ?? null,
            'exp_year' => $card->exp_year ?? null,
            // The first saved card becomes the auto-renewal default;
            // re-saving an existing card keeps its current status.
            'is_default' => $existing?->is_default ?? ! $hasDefault,
        ])->save();

        SavedPaymentMethod::syncLegacyColumns($user);
    }

    protected function onPaymentFailed(object $intent): void
    {
        $meta = self::metadataArray($intent->metadata ?? null);

        $invoice = isset($meta['invoice_id'])
            ? Invoice::query()->find((int) $meta['invoice_id'])
            : Invoice::query()->where('gateway_ref', $intent->id ?? '')->first();

        if (! $invoice || ! $invoice->isPayable()) {
            return;
        }

        $txnId = (string) ($intent->id ?? '');

        if ($txnId !== '' && Payment::query()->where('txn_id', $txnId)->exists()) {
            return;
        }

        $reason = $intent->last_payment_error->message
            ?? $intent->last_payment_error->code
            ?? 'card declined';

        Payment::query()->create([
            'invoice_id' => $invoice->id,
            'gateway' => 'stripe',
            'txn_id' => $txnId !== '' ? $txnId : null,
            'amount' => $invoice->total,
            'currency' => $invoice->currency,
            'status' => 'failed',
            'raw' => ['failure' => (string) $reason],
        ]);

        app(NotificationService::class)->send('invoice.payment_failed', $invoice->user, [
            'invoice' => $invoice,
            'reason' => (string) $reason,
        ]);
    }

    protected function onRefunded(object $charge): void
    {
        $intentId = $charge->payment_intent ?? null;

        if (! $intentId) {
            return;
        }

        // Partial refunds do not reverse the whole invoice locally.
        if (isset($charge->amount, $charge->amount_refunded) && (int) $charge->amount_refunded < (int) $charge->amount) {
            return;
        }

        $invoice = Payment::query()
            ->where('gateway', 'stripe')
            ->where('txn_id', $intentId)
            ->first()?->invoice
            ?? Invoice::query()->where('gateway_ref', $intentId)->orWhere('gateway_ref', $charge->id ?? '')->first();

        if ($invoice && $invoice->status === Invoice::STATUS_PAID) {
            app(BillingService::class)->applyRefund($invoice);
        }
    }

    public function supportsBillingAgreements(): bool
    {
        return true;
    }

    public function createBillingAgreement(User $user): string
    {
        // Ensure the user has a Stripe customer up front: newer API
        // versions no longer create one implicitly from customer_email
        // during setup, and off-session charges need the customer id.
        if (! $user->stripe_customer_id) {
            try {
                $customer = $this->client()->customers->create([
                    'email' => $user->email,
                    'metadata' => ['user_id' => (string) $user->id],
                ]);
                $user->forceFill(['stripe_customer_id' => $customer->id])->save();
            } catch (\Throwable) {
                // Fall back to customer_email session creation below.
            }
        }

        // No payment_method_types: newer Stripe API versions removed
        // it from Checkout Session creation (account defaults apply).
        // Setup sessions carry no line items, and newer API versions
        // require an explicit currency for them.
        $params = [
            'mode' => 'setup',
            'currency' => strtolower((string) config('devliopay.base_currency', 'USD')),
            'customer_email' => $user->email,
            'metadata' => ['type' => 'setup', 'user_id' => (string) $user->id],
            'success_url' => route('wallet.cards').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('wallet.cards'),
        ];

        if ($user->stripe_customer_id) {
            $params['customer'] = $user->stripe_customer_id;
            unset($params['customer_email']);
        }

        $session = $this->client()->checkout->sessions->create($params);

        return $session->url;
    }

    public function charge(Invoice $invoice, User $user): bool
    {
        // Auto-renewals charge the user's default saved card; the
        // legacy users.stripe_pm_id mirror is the fallback for cards
        // saved before multi-card support.
        $customerId = $user->stripe_customer_id;
        $paymentMethodId = $user->defaultSavedPaymentMethod()?->gateway_pm_id ?? $user->stripe_pm_id;

        if (! $customerId || ! $paymentMethodId) {
            return false;
        }

        $currency = strtolower($invoice->currency);
        $units = Currency::gatewayUnits((float) $invoice->total, $invoice->currency);

        if (preg_match('/^[a-z]{3}$/', $currency) !== 1 || $units <= 0) {
            return false;
        }

        try {
            $intent = $this->client()->paymentIntents->create(
                [
                    'amount' => $units,
                    'currency' => $currency,
                    'customer' => $customerId,
                    'payment_method' => $paymentMethodId,
                    'off_session' => true,
                    'confirm' => true,
                    'metadata' => ['invoice_id' => (string) $invoice->id],
                ],
                ['idempotency_key' => 'invoice-'.$invoice->id.'-'.$units.$currency]
            );
        } catch (\Throwable $e) {
            $this->recordChargeFailure($invoice, $user, null, $e->getMessage(), $e);

            return false;
        }

        if ($intent->status === 'succeeded') {
            try {
                app(BillingService::class)->markInvoicePaid($invoice, 'stripe', $intent->id, $intent->toArray());
            } catch (\Throwable $e) {
                Log::error('Stripe charge succeeded but markInvoicePaid failed', [
                    'invoice_id' => $invoice->id,
                    'payment_intent' => $intent->id,
                    'error' => $e->getMessage(),
                ]);
            }

            return true;
        }

        $this->recordChargeFailure($invoice, $user, (string) $intent->id, 'Payment intent status: '.$intent->status);

        return false;
    }

    /**
     * Detach a saved card from its Stripe customer (best effort —
     * deleting the local row is what gates future charges).
     */
    public function detachSavedMethod(SavedPaymentMethod $method): void
    {
        try {
            $this->client()->paymentMethods->detach($method->gateway_pm_id);
        } catch (\Throwable) {
            // Already detached, or the gateway is unreachable; the
            // caller removes the local row regardless.
        }
    }

    protected function recordChargeFailure(Invoice $invoice, User $user, ?string $intentId, string $reason, ?\Throwable $exception = null): void
    {
        // Keep the machine-readable Stripe codes alongside the human
        // message so the UI can explain declines/auth failures.
        $error = $exception && method_exists($exception, 'getError') ? $exception->getError() : null;
        $code = is_object($error) ? ($error->code ?? null) : null;
        $declineCode = $exception && method_exists($exception, 'getDeclineCode') ? $exception->getDeclineCode() : null;

        try {
            Payment::query()->create([
                'invoice_id' => $invoice->id,
                'gateway' => 'stripe',
                'txn_id' => $intentId,
                'amount' => $invoice->total,
                'currency' => $invoice->currency,
                'status' => 'failed',
                'raw' => array_filter([
                    'failure' => $reason,
                    'auto_renew' => true,
                    'code' => $code,
                    'decline_code' => $declineCode,
                ], fn ($v) => $v !== null),
            ]);
        } catch (\Throwable) {
            // Duplicate intent id (idempotent replay) — already recorded.
        }

        app(NotificationService::class)->send('invoice.payment_failed', $user, [
            'invoice' => $invoice,
            'reason' => __('Saved card charge failed.'),
        ]);
    }
}
