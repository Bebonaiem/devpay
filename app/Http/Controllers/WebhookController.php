<?php

namespace App\Http\Controllers;

use App\Services\GatewayManager;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function handle(Request $request, string $gateway)
    {
        $driver = app(GatewayManager::class)->find($gateway);
        abort_if(! $driver, 404);

        if ($driver->handleWebhook($request) === false) {
            return response()->json(['ok' => false], 500);
        }

        return response()->json(['ok' => true]);
    }
}
