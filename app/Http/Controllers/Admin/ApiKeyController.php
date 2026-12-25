<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class ApiKeyController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $q = trim((string) $request->query('q', ''));

        $tokens = PersonalAccessToken::query()
            ->with('tokenable')
            ->where('tokenable_type', User::class)
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('name', 'like', "%{$q}%")
                        ->orWhereHasMorph('tokenable', [User::class], function ($u) use ($q) {
                            $u->where('email', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%");
                        });
                });
            })
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $baseQuery = PersonalAccessToken::query()->where('tokenable_type', User::class);

        $stats = [
            'total' => (clone $baseQuery)->count(),
            'active' => (clone $baseQuery)->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count(),
            'expired' => (clone $baseQuery)->whereNotNull('expires_at')->where('expires_at', '<=', now())->count(),
            'used_24h' => (clone $baseQuery)->where('last_used_at', '>=', now()->subDay())->count(),
        ];

        $abilities = OAuthClient::ABILITIES;

        return view('admin.api-keys.index', compact('tokens', 'stats', 'abilities'));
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
        $token = $owner->createToken($data['name'], $abilities, $expiresAt);

        ActivityLog::record('api_key.created', $owner, ['name' => $data['name'], 'abilities' => $abilities]);

        return back()->with('api_key_once', [
            'name' => $data['name'],
            'owner' => $owner->email,
            'token' => $token->plainTextToken,
        ])->with('status', __('API key created.'));
    }

    public function destroy(int $id)
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        $token = PersonalAccessToken::query()
            ->where('tokenable_type', User::class)
            ->findOrFail($id);

        $name = $token->name;
        $ownerId = $token->tokenable_id;
        $token->delete();

        ActivityLog::record('api_key.revoked', null, ['token_id' => $id, 'name' => $name, 'owner_id' => $ownerId]);

        return back()->with('status', __('API key revoked.'));
    }
}
