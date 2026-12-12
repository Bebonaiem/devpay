<?php

namespace App\Jobs;

use App\Models\WebhookEndpoint;
use App\Services\OutgoingWebhookService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DeliverWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @return array<int, int> seconds between retries */
    public function backoff(): array
    {
        return [60, 300];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public int $endpointId,
        public string $event,
        public array $payload = [],
    ) {}

    public function handle(OutgoingWebhookService $webhooks): void
    {
        $endpoint = WebhookEndpoint::query()->find($this->endpointId);

        if (! $endpoint || ! $endpoint->active) {
            return;
        }

        if (! $webhooks->deliverTo($endpoint, $this->event, $this->payload)) {
            // Transient failure: let an async queue retry with backoff.
            // On the sync driver there is no persisted retry to schedule,
            // and throwing would bubble into the originating request.
            $isSync = config('queue.default') === 'sync';

            if (! $isSync && $this->attempts() < $this->tries) {
                throw new \RuntimeException('Outgoing webhook delivery failed.');
            }
        }
    }
}
