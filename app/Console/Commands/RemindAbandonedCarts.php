<?php

namespace App\Console\Commands;

use App\Models\Cart;
use App\Services\NotificationService;
use Illuminate\Console\Command;

class RemindAbandonedCarts extends Command
{
    protected $signature = 'billing:abandoned-carts';

    protected $description = 'Email users who left items in their cart over a day ago';

    public function handle(NotificationService $notifications): int
    {
        $count = 0;

        $carts = Cart::query()->with('user')
            ->whereNull('reminded_at')
            ->where('updated_at', '<', now()->subDay())
            ->cursor();

        foreach ($carts as $cart) {
            if (empty($cart->payload) || ! $cart->user) {
                continue;
            }

            if (! $notifications->send('cart.abandoned', $cart->user, ['count' => count($cart->payload)])) {
                continue;
            }
            $cart->update(['reminded_at' => now()]);
            $count++;
        }

        $this->info("Reminded {$count} cart(s).");

        return self::SUCCESS;
    }
}
