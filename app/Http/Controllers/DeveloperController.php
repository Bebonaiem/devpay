<?php

namespace App\Http\Controllers;

use App\Models\WebhookEndpoint;
use App\Services\OutgoingWebhookService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DeveloperController extends Controller
{
    public function index(Request $request)
    {
        $endpoints = $request->user()->webhookEndpoints()
            ->with(['deliveries' => fn ($q) => $q->limit(5)])
            ->get();

        return view('developers.index', [
            'endpoints' => $endpoints,
            'events' => WebhookEndpoint::EVENTS,
            'tokens' => $request->user()->tokens()->latest()->get(),
        ]);
    }

    public function storeEndpoint(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'url' => [
                'required',
                'url',
                'max:2000',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! OutgoingWebhookService::isSafeUrl((string) $value)) {
                        $fail(__('Webhook URL must point to a public HTTP(S) address.'));
                    }
                },
            ],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['string', Rule::in(WebhookEndpoint::EVENTS)],
        ]);

        $endpoint = $request->user()->webhookEndpoints()->create([
            'name' => $data['name'],
            'url' => $data['url'],
            'secret' => 'wh_'.Str::random(32),
            'events' => $data['events'],
            'active' => true,
        ]);

        return back()->with('endpoint_secret', $endpoint->secret)
            ->with('status', __('Webhook endpoint created.'));
    }

    public function toggleEndpoint(WebhookEndpoint $endpoint)
    {
        abort_unless($endpoint->user_id === auth()->id(), 403);
        $endpoint->update(['active' => ! $endpoint->active]);

        return back();
    }

    public function destroyEndpoint(WebhookEndpoint $endpoint)
    {
        abort_unless($endpoint->user_id === auth()->id(), 403);
        $endpoint->delete();

        return back()->with('status', __('Endpoint deleted.'));
    }
}
