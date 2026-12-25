<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\WebhookDelivery;
use App\Services\OutgoingWebhookService;
use Illuminate\Http\RedirectResponse;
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

    /** Re-attempt a failed delivery with its stored payload (records a new attempt row). */
    public function redeliver(Request $request, WebhookDelivery $delivery): RedirectResponse
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        if ($delivery->success) {
            return back()->withErrors(['delivery' => __('This delivery already succeeded.')]);
        }

        $endpoint = $delivery->endpoint;

        if (! $endpoint || ! $endpoint->active) {
            return back()->withErrors(['delivery' => __('Endpoint is paused and cannot receive deliveries.')]);
        }

        $ok = app(OutgoingWebhookService::class)->deliverTo($endpoint, $delivery->event, $delivery->payload ?? []);

        ActivityLog::record('webhook_delivery.redelivered', $delivery, ['endpoint_id' => $endpoint->id, 'success' => $ok]);

        return $ok
            ? back()->with('status', __('Delivery succeeded.'))
            : back()->withErrors(['delivery' => __('Delivery failed again. See the deliveries log for details.')]);
    }
}
