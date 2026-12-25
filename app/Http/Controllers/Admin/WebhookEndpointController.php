<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\WebhookEndpoint;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WebhookEndpointController extends Controller
{
    public function index(Request $request): View
    {
        $this->guardAdmin($request);

        $endpoints = WebhookEndpoint::query()
            ->with('user')
            ->withCount('deliveries')
            ->latest()
            ->paginate(25);

        return view('admin.webhooks.index', compact('endpoints'));
    }

    public function toggle(Request $request, WebhookEndpoint $endpoint): RedirectResponse
    {
        $this->guardAdmin($request);

        $endpoint->update(['active' => ! $endpoint->active]);

        ActivityLog::record('webhook_endpoint.toggled', $endpoint, ['active' => $endpoint->active]);

        return back()->with('status', $endpoint->active ? __('Endpoint resumed.') : __('Endpoint paused.'));
    }

    public function destroy(Request $request, WebhookEndpoint $endpoint): RedirectResponse
    {
        $this->guardAdmin($request);

        $ownerId = $endpoint->user_id;
        $endpoint->delete();

        ActivityLog::record('webhook_endpoint.deleted', null, ['endpoint_id' => $endpoint->id, 'user_id' => $ownerId]);

        return back()->with('status', __('Endpoint deleted.'));
    }

    protected function guardAdmin(Request $request): void
    {
        abort_unless($request->user()?->hasRole('admin'), 403);
    }
}
