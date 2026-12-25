<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class OAuthClientController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $q = trim((string) $request->query('q', ''));

        $clients = OAuthClient::query()
            ->with(['user', 'tokens'])
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('name', 'like', "%{$q}%")
                        ->orWhere('client_id', 'like', "%{$q}%")
                        ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"));
                });
            })
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $stats = [
            'total' => OAuthClient::query()->count(),
            'active' => OAuthClient::query()->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count(),
            'expired' => OAuthClient::query()->whereNotNull('expires_at')->where('expires_at', '<=', now())->count(),
            'tokens' => PersonalAccessToken::query()->where('tokenable_type', OAuthClient::class)->count(),
        ];

        $abilities = OAuthClient::ABILITIES;

        return view('admin.oauth-clients.index', compact('clients', 'stats', 'abilities'));
    }

    public function store(Request $request)
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $data = $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
            'name' => ['required', 'string', 'max:255'],
            'abilities' => ['nullable', 'array'],
            'abilities.*' => ['string', 'in:'.implode(',', OAuthClient::ABILITIES)],
            'expires' => ['nullable', 'string', 'in:30days,90days,never'],
        ]);

        $owner = User::query()->where('email', $data['email'])->firstOrFail();

        $expiresAt = match ($data['expires'] ?? 'never') {
            '30days' => now()->addDays(30),
            '90days' => now()->addDays(90),
            default => null,
        };

        $abilities = $data['abilities'] ?? ['invoices:read', 'services:read'];

        $client = OAuthClient::query()->create([
            'user_id' => $owner->id,
            'name' => $data['name'],
            'abilities' => $abilities,
            'expires_at' => $expiresAt,
        ]);

        $token = $client->createToken($client->name, $abilities, $expiresAt);

        ActivityLog::record('oauth_client.created', $client, ['owner_id' => $owner->id, 'name' => $client->name]);

        return back()->with('oauth_client_once', [
            'name' => $client->name,
            'owner' => $owner->email,
            'client_id' => $client->client_id,
            'secret' => $token->plainTextToken,
        ])->with('status', __('OAuth client created.'));
    }

    public function rotate(OAuthClient $client)
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        if ($client->isExpired()) {
            return back()->withErrors(['client' => __('This client has expired and cannot be rotated.')]);
        }

        $client->tokens()->delete();
        $token = $client->createToken($client->name, $client->abilities ?? ['services:read'], $client->expires_at);

        ActivityLog::record('oauth_client.rotated', $client);

        return back()->with('oauth_client_once', [
            'name' => $client->name,
            'owner' => $client->user?->email ?? '—',
            'client_id' => $client->client_id,
            'secret' => $token->plainTextToken,
        ])->with('status', __('Client secret rotated.'));
    }

    public function destroy(OAuthClient $client)
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        $name = $client->name;
        $client->tokens()->delete();
        $client->delete();

        ActivityLog::record('oauth_client.revoked', null, ['name' => $name]);

        return back()->with('status', __('OAuth client revoked.'));
    }
}
