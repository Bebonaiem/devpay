<?php

namespace App\Http\Controllers;

use App\Models\OAuthClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ApiClientController extends Controller
{
    /**
     * Create an API client for the signed-in user and mint its secret
     * (a Sanctum token owned by the client). The plain secret is
     * flashed exactly once, mirroring personal API tokens.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'abilities' => ['nullable', 'array'],
            'abilities.*' => ['string', 'in:invoices:read,services:read,services:reinstall'],
            'expires' => ['nullable', 'string', 'in:30days,90days,never'],
        ]);

        $expiresAt = match ($data['expires'] ?? 'never') {
            '30days' => now()->addDays(30),
            '90days' => now()->addDays(90),
            default => null,
        };

        $abilities = $data['abilities'] ?? ['invoices:read', 'services:read'];

        $client = OAuthClient::query()->create([
            'user_id' => $request->user()->id,
            'name' => $request->string('name')->toString(),
            'abilities' => $abilities,
            'expires_at' => $expiresAt,
        ]);

        $token = $client->createToken($client->name, $abilities, $expiresAt);

        return back()->with('api_client', [
            'secret' => $token->plainTextToken,
            'client_id' => $client->client_id,
            'name' => $client->name,
        ]);
    }

    /** Rotate a client's secret: revoke the old token(s), mint a fresh one with the same abilities/expiry. */
    public function rotate(Request $request, OAuthClient $client): RedirectResponse
    {
        abort_unless($client->user_id === $request->user()->id, 403);

        if ($client->isExpired()) {
            return back()->withErrors(['client' => __('This client has expired and cannot be rotated.')]);
        }

        $client->tokens()->delete();

        $token = $client->createToken($client->name, $client->abilities ?? ['services:read'], $client->expires_at);

        return back()->with('api_client', [
            'secret' => $token->plainTextToken,
            'client_id' => $client->client_id,
            'name' => $client->name,
        ]);
    }

    /** Revoke a client and delete its token(s) immediately. */
    public function destroy(Request $request, OAuthClient $client): RedirectResponse
    {
        abort_unless($client->user_id === $request->user()->id, 403);

        $client->tokens()->delete();
        $client->delete();

        return back()->with('status', __('API client revoked.'));
    }
}
