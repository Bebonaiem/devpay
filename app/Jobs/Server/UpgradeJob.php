<?php

namespace App\Jobs\Server;

use App\Models\Product;
use App\Models\Service;
use App\Services\ProvisioningService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class UpgradeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 120;

    public $tries = 1;

    public function __construct(public Service $service, public int $productId) {}

    public function handle(): void
    {
        $service = $this->service->fresh();

        if (! $service || $service->status === Service::STATUS_TERMINATED) {
            return;
        }

        $product = Product::find($this->productId);

        if (! $product) {
            throw new \RuntimeException('Upgrade target product '.$this->productId.' not found.');
        }

        if (! app(ProvisioningService::class)->upgradeServerNow($service, $product)) {
            throw new \RuntimeException('Upgrade failed for service '.$service->id);
        }
    }
}
