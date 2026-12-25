<?php

namespace App\Http\Controllers;

use App\Services\GatewayManager;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function handle(Request $request, string $gateway, ?string $instance = null)
    {
        $manager = app(GatewayManager::class);
        $driver = $instance !== null && ctype_digit($instance)
            ? $manager->findByInstanceId((int) $instance)
            : $manager->find($gateway);

        abort_if(! $driver || $driver->slug() !== strtolower($gateway), 404);

        if ($driver->handleWebhook($request) === false) {
            return response()->json(['ok' => false], 500);
        }

        return response()->json(['ok' => true]);
    }
}
