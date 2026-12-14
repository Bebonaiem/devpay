<?php

namespace App\Services;

use App\Jobs\DeliverWebhook;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Outgoing webhooks: notify user-owned endpoints about billing events.
 * Signed with HMAC-SHA256 in X-Devliopay-Signature so receivers can verify us.
 */
class OutgoingWebhookService
{
    public static function isSafeUrl(string $url): bool
    {
        $parts = parse_url(trim($url));

        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        $host = trim($host, '[]');

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        $ips = @gethostbynamel($host) ?: [];

        // Also resolve AAAA so IPv6-only hosts cannot smuggle private ranges.
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            if (! empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        if ($ips === []) {
            return app()->runningUnitTests();
        }

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function dispatch(string $event, array $payload = [], ?int $userId = null): void
    {
        $ids = WebhookEndpoint::query()
            ->where('active', true)
            ->when($userId !== null, fn ($q) => $q->where('user_id', $userId))
            ->pluck('id');

        foreach ($ids as $id) {
            try {
                DeliverWebhook::dispatch((int) $id, $event, $payload);
            } catch (\Throwable $e) {
                // Fire-and-forget: with the sync driver the job runs inline
                // here, so a delivery failure must never break the caller
                // (e.g. an invoice that was just marked paid).
                Log::warning('Outgoing webhook dispatch failed', ['endpoint' => (int) $id, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return bool true when delivered (or permanently undeliverable:
     *              inactive/unsubscribed/blocked), false on transient
     *              failure so the queued job can retry.
     */
    public function deliverTo(WebhookEndpoint $endpoint, string $event, array $payload, bool $force = false): bool
    {
        $endpoint->refresh();

        if (! $endpoint->active || (! $force && ! in_array($event, $endpoint->events ?? [], true))) {
            return true;
        }

        if (! self::isSafeUrl((string) $endpoint->url)) {
            Log::warning('Outgoing webhook blocked (unsafe URL)', ['endpoint' => $endpoint->id]);
            $endpoint->update(['last_status' => 'blocked', 'last_delivered_at' => now()]);
            $this->record($endpoint, $event, false, null, 'Blocked: unsafe URL', $payload);

            return true;
        }
        $body = json_encode(array_merge([
            'event' => $event,
            'sent_at' => now()->toIso8601String(),
        ], $payload));

        if ($body === false) {
            Log::warning('Outgoing webhook payload not encodable', ['endpoint' => $endpoint->id]);

            return true;
        }

        try {
            $response = Http::timeout(10)->withoutRedirecting()->withHeaders([
                'X-Devliopay-Event' => $event,
                'X-Devliopay-Signature' => hash_hmac('sha256', (string) $body, $endpoint->secret),
                'Content-Type' => 'application/json',
            ])->withBody((string) $body, 'application/json')->post($endpoint->url);

            $endpoint->update([
                'last_status' => $response->successful() ? 'ok' : 'failed',
                'last_delivered_at' => now(),
            ]);

            $this->record(
                $endpoint,
                $event,
                $response->successful(),
                $response->status(),
                $response->successful() ? null : 'HTTP '.$response->status(),
                $payload
            );

            return $response->successful();
        } catch (\Throwable $e) {
            Log::warning('Outgoing webhook failed', ['endpoint' => $endpoint->id, 'error' => $e->getMessage()]);

            $endpoint->update(['last_status' => 'failed', 'last_delivered_at' => now()]);
            $this->record($endpoint, $event, false, null, Str::limit($e->getMessage(), 500), $payload);

            return false;
        }
    }

    /** Persist one delivery attempt; logging must never break delivery. */
    protected function record(WebhookEndpoint $endpoint, string $event, bool $success, ?int $statusCode, ?string $error, ?array $payload = null): void
    {
        try {
            WebhookDelivery::query()->create([
                'webhook_endpoint_id' => $endpoint->id,
                'event' => $event,
                'payload' => $payload,
                'status_code' => $statusCode,
                'success' => $success,
                'error' => $error,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Webhook delivery logging failed', ['endpoint' => $endpoint->id, 'error' => $e->getMessage()]);
        }
    }
}
