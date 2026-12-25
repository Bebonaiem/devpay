<?php

namespace Gateways\PayPal;

use App\Contracts\PaymentGateway;
use App\Models\ActivityLog;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\BillingService;
use App\Services\GatewayManager;
use App\Traits\InstanceConfigurable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * PayPal Checkout (v2 Orders API).
 * Drop-in gateway auto-discovered by GatewayManager.
 */
class Gateway implements PaymentGateway
{
    use InstanceConfigurable;

    protected string $cfgKind = 'gateway';

    public function slug(): string
    {
        return 'paypal';
    }

    protected function clientId(): ?string
    {
        return $this->cfg('client_id');
    }

    protected function clientSecret(): ?string
    {
        return $this->cfg('client_secret');
    }

    protected function isLive(): bool
    {
        return $this->cfg('mode', 'sandbox') === 'live';
    }

    protected function baseUrl(): string
    {
        return $this->isLive()
            ? 'https://api-m.paypal.com'
            : 'https://api-m.sandbox.paypal.com';
    }

    /**
     * Obtain an OAuth2 bearer access token from PayPal.
     */
    protected function getAccessToken(): string
    {
        $clientId = $this->clientId();
        $secret = $this->clientSecret();

        abort_if(! $clientId || ! $secret, 422, 'PayPal is not configured.');

        $response = Http::asForm()
            ->withBasicAuth($clientId, $secret)
            ->timeout(12)
            ->post($this->baseUrl().'/v1/oauth2/token', [
                'grant_type' => 'client_credentials',
            ]);

        if ($response->failed() || ! $response->json('access_token')) {
            throw new \RuntimeException('PayPal authentication failed: '.$response->body());
        }

        return (string) $response->json('access_token');
    }

    /**
     * Start a payment session and redirect client to PayPal approve link.
     */
    public function pay(Invoice $invoice): string
    {
        $token = $this->getAccessToken();

        $payload = [
            'intent' => 'CAPTURE',
            'purchase_units' => [
                [
                    'reference_id' => (string) $invoice->id,
                    'description' => 'Invoice '.$invoice->displayNumber(),
                    'custom_id' => (string) $invoice->id,
                    'amount' => [
                        'currency_code' => strtoupper($invoice->currency),
                        'value' => Currency::gatewayValue((float) $invoice->total, $invoice->currency),
                    ],
                ],
            ],
            'application_context' => [
                'brand_name' => config('app.name'),
                'landing_page' => 'NO_PREFERENCE',
                'user_action' => 'PAY_NOW',
                'return_url' => route('checkout.success', $invoice),
                'cancel_url' => route('invoices.show', $invoice),
            ],
        ];

        $response = Http::withToken($token)
            ->timeout(15)
            ->post($this->baseUrl().'/v2/checkout/orders', $payload);

        if ($response->failed()) {
            throw new \RuntimeException('PayPal order creation failed: '.$response->body());
        }

        $order = $response->json();
        $orderId = (string) ($order['id'] ?? '');

        $invoice->update([
            'gateway' => 'paypal',
            'gateway_ref' => $orderId,
        ]);

        $approveUrl = null;
        foreach (($order['links'] ?? []) as $link) {
            if (($link['rel'] ?? '') === 'approve') {
                $approveUrl = $link['href'] ?? null;
                break;
            }
        }

        if (! $approveUrl) {
            throw new \RuntimeException('No approve link returned by PayPal.');
        }

        return $approveUrl;
    }

    protected function webhookId(): ?string
    {
        return $this->cfg('webhook_id');
    }

    /**
     * Verify a PayPal webhook signature server-side.
     * Returns true when PayPal confirms VERIFIED, false otherwise.
     */
    protected function verifyWebhookSignature(Request $request): bool
    {
        $webhookId = $this->webhookId();

        if (! $webhookId) {
            Log::warning('PayPal webhook received without a configured webhook ID.');

            return false;
        }

        try {
            $token = $this->getAccessToken();
            $response = Http::withToken($token)
                ->timeout(12)
                ->post($this->baseUrl().'/v1/notifications/verify-webhook-signature', [
                    'transmission_id' => (string) $request->header('PAYPAL-TRANSMISSION-ID', ''),
                    'transmission_time' => (string) $request->header('PAYPAL-TRANSMISSION-TIME', ''),
                    'cert_url' => (string) $request->header('PAYPAL-CERT-URL', ''),
                    'auth_algo' => (string) $request->header('PAYPAL-AUTH-ALGO', ''),
                    'transmission_sig' => (string) $request->header('PAYPAL-TRANSMISSION-SIG', ''),
                    'webhook_id' => $webhookId,
                    'webhook_event' => json_decode($request->getContent(), true),
                ]);

            return $response->successful()
                && strtoupper((string) $response->json('verification_status')) === 'VERIFIED';
        } catch (\Throwable $e) {
            Log::warning('PayPal webhook verification failed', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Fetch a capture from PayPal and confirm it is completed for the expected invoice.
     */
    protected function verifyCapture(string $captureId, Invoice $invoice): bool
    {
        try {
            $token = $this->getAccessToken();
            $response = Http::withToken($token)
                ->timeout(12)
                ->get($this->baseUrl()."/v2/payments/captures/{$captureId}");

            if ($response->failed()) {
                return false;
            }

            $data = $response->json();
            $status = strtoupper((string) ($data['status'] ?? ''));
            $value = (string) ($data['amount']['value'] ?? '');
            $currency = strtoupper((string) ($data['amount']['currency_code'] ?? ''));
            $customId = (string) ($data['custom_id'] ?? '');

            if ($status !== 'COMPLETED') {
                return false;
            }

            if ($customId !== '' && $customId !== (string) $invoice->id) {
                return false;
            }

            return $this->amountsMatch($value, $currency, $invoice);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Money arrived but does not match the invoice: keep a failed Payment
     * row and an activity-log entry so staff can reconcile manually
     * instead of the capture vanishing into a log line.
     */
    protected function recordMismatch(Invoice $invoice, ?string $captureId, string $value, string $currency, mixed $raw = []): void
    {
        try {
            Payment::query()->create([
                'invoice_id' => $invoice->id,
                'gateway' => 'paypal',
                'txn_id' => null,
                'amount' => is_numeric($value) ? (float) $value : 0,
                'currency' => $currency !== '' ? $currency : $invoice->currency,
                'status' => 'failed',
                'raw' => [
                    'mismatch' => true,
                    'capture_id' => $captureId,
                    'expected' => ['amount' => (float) $invoice->total, 'currency' => $invoice->currency],
                    'received' => ['amount' => $value, 'currency' => $currency],
                    'detail' => is_array($raw) ? $raw : ['raw' => (string) $raw],
                ],
            ]);

            ActivityLog::record('paypal.amount_mismatch', $invoice, [
                'capture_id' => $captureId,
                'expected_amount' => (float) $invoice->total,
                'expected_currency' => $invoice->currency,
                'received_amount' => $value,
                'received_currency' => $currency,
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to record PayPal mismatch', ['invoice' => $invoice->id, 'error' => $e->getMessage()]);
        }
    }

    protected function amountsMatch(string $value, string $currency, Invoice $invoice): bool
    {
        if (strtoupper($currency) !== strtoupper((string) $invoice->currency)) {
            return false;
        }

        $expected = Currency::gatewayValue((float) $invoice->total, (string) $invoice->currency);

        return abs((float) $value - (float) $expected) < 0.01;
    }

    /**
     * Handle PayPal webhook notifications (CHECKOUT.ORDER.APPROVED / PAYMENT.CAPTURE.COMPLETED).
     */
    public function handleWebhook(Request $request): bool
    {
        if (! $this->verifyWebhookSignature($request)) {
            abort(400, 'Invalid webhook signature.');
        }

        $event = $request->input('event_type');
        $resource = $request->input('resource', []);

        if ($event === 'CHECKOUT.ORDER.APPROVED') {
            $orderId = $resource['id'] ?? null;
            if ($orderId) {
                $this->captureOrder($orderId);
            }

            return true;
        }

        if ($event === 'PAYMENT.CAPTURE.COMPLETED') {
            $customId = $resource['custom_id'] ?? null;
            $captureId = $resource['id'] ?? null;
            $value = (string) ($resource['amount']['value'] ?? '');
            $currency = strtoupper((string) ($resource['amount']['currency_code'] ?? ''));

            if (! $customId || ! $captureId) {
                return true;
            }

            $invoice = Invoice::query()->find($customId);

            if (! $invoice || ! $invoice->isPayable()) {
                return true;
            }

            if (! $this->amountsMatch($value, $currency, $invoice)) {
                Log::warning('PayPal webhook amount mismatch', [
                    'invoice' => $invoice->id, 'value' => $value, 'currency' => $currency,
                ]);
                $this->recordMismatch($invoice, (string) $captureId, $value, $currency, $resource);

                return true;
            }

            if (! $this->verifyCapture((string) $captureId, $invoice)) {
                Log::warning('PayPal capture verification failed', [
                    'invoice' => $invoice->id, 'capture' => $captureId,
                ]);

                return false;
            }

            app(BillingService::class)->markInvoicePaid(
                $invoice,
                'paypal',
                (string) $captureId,
                $resource
            );
        }

        return true;
    }

    /**
     * Verify and capture a PayPal order on checkout return.
     * Ensures payment completes even when webhooks cannot reach the app.
     *
     * @return array{ok: bool, message: string}
     */
    public function verifyCheckoutSession(string $orderId, ?int $expectedInvoiceId = null): array
    {
        if (! $this->clientId() || ! $this->clientSecret()) {
            return ['ok' => false, 'message' => 'PayPal is not configured.'];
        }

        try {
            $token = $this->getAccessToken();
            $response = Http::withToken($token)
                ->timeout(15)
                ->get($this->baseUrl()."/v2/checkout/orders/{$orderId}");

            if ($response->failed()) {
                return ['ok' => false, 'message' => 'PayPal order lookup failed.'];
            }

            $order = $response->json();
            $unit = $order['purchase_units'][0] ?? [];
            $refId = (string) ($unit['custom_id'] ?? $unit['reference_id'] ?? '');

            if ($expectedInvoiceId !== null && $refId !== '' && (int) $refId !== $expectedInvoiceId) {
                return ['ok' => false, 'message' => 'Order does not belong to this invoice.'];
            }

            $invoice = $refId !== '' ? Invoice::query()->find((int) $refId) : null;

            if (! $invoice) {
                return ['ok' => false, 'message' => 'Invoice not found.'];
            }

            if (! $invoice->isPayable()) {
                return ['ok' => true, 'message' => 'Invoice is already paid.'];
            }

            $status = strtoupper((string) ($order['status'] ?? ''));

            if ($status === 'COMPLETED') {
                $capture = $unit['payments']['captures'][0] ?? [];
                $captureId = (string) ($capture['id'] ?? '');

                if ($captureId === '') {
                    return ['ok' => false, 'message' => 'PayPal capture id is missing.'];
                }
                $value = (string) ($capture['amount']['value'] ?? '');
                $currency = strtoupper((string) ($capture['amount']['currency_code'] ?? ''));

                if ($value === '' || ! $this->amountsMatch($value, $currency, $invoice)) {
                    $this->recordMismatch($invoice, $captureId !== '' ? $captureId : null, $value, $currency, $order);

                    return ['ok' => false, 'message' => 'Order amount does not match the invoice total.'];
                }

                app(BillingService::class)->markInvoicePaid($invoice, 'paypal', $captureId, $order);

                return ['ok' => true, 'message' => 'Payment verified and invoice marked as paid.'];
            }

            if ($status === 'APPROVED') {
                $captured = $this->captureOrder($orderId);

                if ($captured && ! $invoice->fresh()->isPayable()) {
                    return ['ok' => true, 'message' => 'Payment verified and invoice marked as paid.'];
                }

                return ['ok' => false, 'message' => 'PayPal capture did not complete.'];
            }

            return ['ok' => false, 'message' => 'Order is not approved yet ('.($status ?: 'unknown').').'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'PayPal error: '.$e->getMessage()];
        }
    }

    /**
     * Capture an approved PayPal order.
     */
    public function captureOrder(string $orderId): ?array
    {
        try {
            $token = $this->getAccessToken();
            $response = Http::withToken($token)
                ->timeout(15)
                ->post($this->baseUrl()."/v2/checkout/orders/{$orderId}/capture");

            if ($response->successful()) {
                $data = $response->json();
                $units = $data['purchase_units'] ?? [];
                $capture = $units[0]['payments']['captures'][0] ?? [];
                $customId = $capture['custom_id']
                    ?? $units[0]['reference_id']
                    ?? null;
                $captureId = $capture['id'] ?? $orderId;
                $captureStatus = strtoupper((string) ($capture['status'] ?? ''));
                $captureValue = (string) ($capture['amount']['value'] ?? '');
                $captureCurrency = strtoupper((string) ($capture['amount']['currency_code'] ?? ''));

                $orderStatus = strtoupper((string) ($data['status'] ?? ''));
                $captureCompleted = $captureStatus === 'COMPLETED' || ($captureStatus === '' && $orderStatus === 'COMPLETED');

                if ($customId && $captureCompleted) {
                    $invoice = Invoice::query()->find($customId);
                    if ($invoice && $invoice->isPayable()) {
                        if ($captureValue === '' || ! $this->amountsMatch($captureValue, $captureCurrency, $invoice)) {
                            Log::warning('PayPal capture amount mismatch', [
                                'invoice' => $invoice->id, 'value' => $captureValue, 'currency' => $captureCurrency,
                            ]);
                            $this->recordMismatch($invoice, (string) $captureId, $captureValue, $captureCurrency, $data);

                            return $data;
                        }

                        app(BillingService::class)->markInvoicePaid(
                            $invoice,
                            'paypal',
                            $captureId,
                            $data
                        );
                    }
                }

                return $data;
            }
        } catch (\Throwable $e) {
            Log::error('PayPal capture error', ['order_id' => $orderId, 'error' => $e->getMessage()]);
        }

        return null;
    }

    /**
     * Test API credentials connectivity.
     *
     * @return array{ok: bool, message: string}
     */
    public function testConnection(): array
    {
        if (! $this->clientId() || ! $this->clientSecret()) {
            return ['ok' => false, 'message' => 'Please provide both Client ID and Client Secret.'];
        }

        try {
            $this->getAccessToken();
            $mode = $this->isLive() ? 'live' : 'sandbox';

            return ['ok' => true, 'message' => "Successfully connected to PayPal ({$mode} mode)."];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Connection test failed: '.$e->getMessage()];
        }
    }

    /**
     * Refund a paid invoice through PayPal.
     *
     * @return array{ok: bool, message: string}
     */
    public function refund(Invoice $invoice): array
    {
        if ($invoice->status !== Invoice::STATUS_PAID) {
            return ['ok' => false, 'message' => 'Only paid invoices can be refunded.'];
        }

        $payment = $invoice->payments()
            ->where('gateway', 'paypal')
            ->where('status', 'succeeded')
            ->latest()
            ->first();

        if (! $payment || empty($payment->txn_id)) {
            return ['ok' => false, 'message' => 'No refundable PayPal transaction found for this invoice.'];
        }

        try {
            $token = $this->getAccessToken();
            $captureId = $payment->txn_id;

            $response = Http::withToken($token)
                ->timeout(15)
                ->post($this->baseUrl()."/v2/payments/captures/{$captureId}/refund", [
                    'amount' => [
                        'currency_code' => strtoupper($invoice->currency),
                        'value' => Currency::gatewayValue((float) $invoice->total, $invoice->currency),
                    ],
                    'note_to_payer' => 'Refund for invoice #'.$invoice->displayNumber(),
                ]);

            if ($response->successful()) {
                app(BillingService::class)->applyRefund($invoice);

                return ['ok' => true, 'message' => 'Refunded successfully via PayPal.'];
            }

            return ['ok' => false, 'message' => 'PayPal refund failed: '.$response->body()];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'PayPal error: '.$e->getMessage()];
        }
    }

    public function supportsBillingAgreements(): bool
    {
        return false;
    }

    public function createBillingAgreement(User $user): string
    {
        abort(422, 'PayPal saved cards not supported.');
    }

    public function charge(Invoice $invoice, User $user): bool
    {
        return false;
    }
}
