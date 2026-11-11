<?php

namespace App\Services;

use App\Jobs\DeliverWebhook;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Outgoing webhooks: notify user-owned endpoints about billing events.
 * Signed with HMAC-SHA256 in X-Devliopay-Signature so receivers can verify us.
 */
class OutgoingWebhookService
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function dispatch(string $event, array $payload = []): void
    {
        $ids = WebhookEndpoint::query()
            ->where('active', true)
            ->pluck('id');

        foreach ($ids as $id) {
            DeliverWebhook::dispatch((int) $id, $event, $payload);
        }
    }

    /** @param array<string, mixed> $payload */
    public function deliverTo(WebhookEndpoint $endpoint, string $event, array $payload): void
    {
        $endpoint->refresh();

        if (! $endpoint->active || ! in_array($event, $endpoint->events ?? [], true)) {
            return;
        }
        $body = json_encode(array_merge([
            'event' => $event,
            'sent_at' => now()->toIso8601String(),
        ], $payload));

        try {
            $response = Http::timeout(10)->withHeaders([
                'X-Devliopay-Event' => $event,
                'X-Devliopay-Signature' => hash_hmac('sha256', (string) $body, $endpoint->secret),
                'Content-Type' => 'application/json',
            ])->withBody((string) $body, 'application/json')->post($endpoint->url);

            $endpoint->update([
                'last_status' => $response->successful() ? 'ok' : 'failed',
                'last_delivered_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Outgoing webhook failed', ['endpoint' => $endpoint->id, 'error' => $e->getMessage()]);

            $endpoint->update(['last_status' => 'failed', 'last_delivered_at' => now()]);
        }
    }
}
