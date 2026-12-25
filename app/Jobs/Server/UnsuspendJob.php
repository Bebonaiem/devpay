<?php

namespace App\Jobs\Server;

use App\Models\Service;
use App\Services\ProvisioningService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class UnsuspendJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 120;

    public $tries = 1;

    public function __construct(public Service $service) {}

    public function handle(): void
    {
        $service = $this->service->fresh();

        if (! $service || $service->status === Service::STATUS_TERMINATED) {
            return;
        }

        if (! app(ProvisioningService::class)->unsuspendServerNow($service)) {
            throw new \RuntimeException('Unsuspend failed for service '.$service->id);
        }
    }
}
