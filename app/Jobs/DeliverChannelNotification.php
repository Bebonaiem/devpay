<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Discord/Telegram delivery, queued so a slow chat provider can never
 * block (or fail) the originating request / payment webhook.
 */
class DeliverChannelNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function __construct(
        public string $channel,
        public string $target,
        public string $secret,
        public string $message,
    ) {}

    public function handle(): void
    {
        try {
            if ($this->channel === 'discord') {
                $response = Http::timeout(10)->withoutRedirecting()->post($this->target, [
                    'content' => $this->message,
                    'allowed_mentions' => ['parse' => []],
                ]);
            } else {
                $response = Http::timeout(10)->withoutRedirecting()->post("https://api.telegram.org/bot{$this->secret}/sendMessage", [
                    'chat_id' => $this->target,
                    'text' => $this->message,
                ]);
            }

            if (! $response->successful()) {
                Log::warning('Channel notification failed', ['channel' => $this->channel, 'status' => $response->status()]);
                // Thrown so the queue retries (tries=3); a 4xx from Discord
                // will simply exhaust retries into failed_jobs.
                throw new \RuntimeException("Channel notification HTTP {$response->status()}");
            }
        } catch (\RuntimeException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('Channel notification failed', ['channel' => $this->channel, 'error' => $e->getMessage()]);
            throw $e;
        }
    }
}
