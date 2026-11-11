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

        $driver->handleWebhook($request);

        return response()->json(['ok' => true]);
    }
}
