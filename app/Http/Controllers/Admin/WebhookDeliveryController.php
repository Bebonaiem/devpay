<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WebhookDelivery;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WebhookDeliveryController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $deliveries = WebhookDelivery::query()
            ->with(['endpoint.user'])
            ->latest()
            ->paginate(25);

        return view('admin.webhook-deliveries.index', compact('deliveries'));
    }
}
