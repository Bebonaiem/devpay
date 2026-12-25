<?php

namespace App\Services;

use App\Models\Referral;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * OAuth2 authorization-code sign-in for Google and Discord, driven by
 * admin settings (social.{provider}_client_id / _client_secret,
 * encrypted at rest like every setting). A provider is enabled only
 * when BOTH fields are set. Implemented directly over Http so no extra
 * dependency is introduced; access tokens are never logged or stored.
 */
class SocialLoginService
{
    /** @var array<string, array{auth: string, token: string, userinfo: string, scopes: string}> */
    protected array $providers = [
        'google' => [
            'auth' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token' => 'https://oauth2.googleapis.com/token',
            'userinfo' => 'https://openidconnect.googleapis.com/v1/userinfo',
            'scopes' => 'openid email profile',
        ],
        'discord' => [
            'auth' => 'https://discord.com/oauth2/authorize',
            'token' => 'https://discord.com/api/oauth2/token',
            'userinfo' => 'https://discord.com/api/users/@me',
            'scopes' => 'identify email',
        ],
    ];

    /** @return array<int, string> Provider keys with credentials configured. */
    public function enabledProviders(): array
    {
        return array_values(array_filter(
            array_keys($this->providers),
            fn (string $provider) => $this->credentials($provider) !== null
        ));
    }

    /** @return array{client_id: string, client_secret: string}|null */
    public function credentials(string $provider): ?array
    {
        if (! isset($this->providers[$provider])) {
            return null;
        }

        $id = trim((string) Setting::get("social.{$provider}_client_id", ''));
        $secret = trim((string) Setting::get("social.{$provider}_client_secret", ''));

        return ($id !== '' && $secret !== '') ? ['client_id' => $id, 'client_secret' => $secret] : null;
    }

    public function authorizationUrl(string $provider, string $redirectUri, string $state): string
    {
        $credentials = $this->credentials($provider);
        abort_unless($credentials !== null && isset($this->providers[$provider]), 404);

        return $this->providers[$provider]['auth'].'?'.http_build_query([
            'client_id' => $credentials['client_id'],
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => $this->providers[$provider]['scopes'],
            'state' => $state,
        ]);
    }

    /** Exchange an authorization code for an access token (never logged). */
    public function exchangeCode(string $provider, string $code, string $redirectUri): ?string
    {
        $credentials = $this->credentials($provider);

        if ($credentials === null || ! isset($this->providers[$provider])) {
            return null;
        }

        try {
            $response = Http::asForm()->timeout(15)->post($this->providers[$provider]['token'], [
                'client_id' => $credentials['client_id'],
                'client_secret' => $credentials['client_secret'],
                'code' => $code,
                'grant_type' => 'authorization_code',
                'redirect_uri' => $redirectUri,
            ]);

            $token = $response->json('access_token');

            return is_string($token) && $token !== '' ? $token : null;
        } catch (\Throwable $e) {
            Log::warning('Social token exchange failed', ['provider' => $provider, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Fetch and normalize the provider profile.
     *
     * @return array{id: string, email: ?string, name: ?string, avatar: ?string, email_verified: bool}|null
     */
    public function fetchProfile(string $provider, string $accessToken): ?array
    {
        if (! isset($this->providers[$provider])) {
            return null;
        }

        try {
            $response = Http::withToken($accessToken)->timeout(15)->get($this->providers[$provider]['userinfo']);

            if ($response->failed()) {
                return null;
            }

            $data = $response->json();

            if (! is_array($data)) {
                return null;
            }

            return $provider === 'google'
                ? $this->normalizeGoogle($data)
                : $this->normalizeDiscord($data);
        } catch (\Throwable $e) {
            Log::warning('Social profile fetch failed', ['provider' => $provider, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Find, link or create the local user for a verified provider profile.
     * Linking by email requires the provider to have verified that email;
     * otherwise an attacker could take over an existing account.
     *
     * @param  array{id: string, email: ?string, name: ?string, avatar: ?string, email_verified: bool}  $profile
     * @return array{status: string, user: ?User, created: bool}
     */
    public function resolveUser(string $provider, array $profile, ?string $referralCode = null): array
    {
        $existing = User::query()
            ->where('provider', $provider)
            ->where('provider_id', $profile['id'])
            ->first();

        if ($existing) {
            if ($profile['avatar'] && $profile['avatar'] !== $existing->avatar) {
                $existing->forceFill(['avatar' => $profile['avatar']])->save();
            }

            return ['status' => 'ok', 'user' => $existing, 'created' => false];
        }

        $email = $profile['email'] ? strtolower(trim($profile['email'])) : null;

        if ($email === null || $email === '') {
            return ['status' => 'no_email', 'user' => null, 'created' => false];
        }

        $byEmail = User::query()->where('email', $email)->first();

        if ($byEmail) {
            if (! $profile['email_verified']) {
                return ['status' => 'conflict', 'user' => null, 'created' => false];
            }

            if ($byEmail->provider !== null && $byEmail->provider !== $provider) {
                return ['status' => 'conflict', 'user' => null, 'created' => false];
            }

            $byEmail->forceFill([
                'provider' => $provider,
                'provider_id' => $profile['id'],
                'avatar' => $profile['avatar'] ?: $byEmail->avatar,
            ])->save();

            return ['status' => 'ok', 'user' => $byEmail, 'created' => false];
        }

        try {
            $user = $this->createUser($provider, $profile, $email, $referralCode);
        } catch (UniqueConstraintViolationException) {
            // Concurrent callback won the race: use its row.
            $winner = User::query()->where('provider', $provider)->where('provider_id', $profile['id'])->first();

            return ['status' => $winner ? 'ok' : 'conflict', 'user' => $winner, 'created' => false];
        }

        return ['status' => 'ok', 'user' => $user, 'created' => true];
    }

    /**
     * @param  array{id: string, email: ?string, name: ?string, avatar: ?string, email_verified: bool}  $profile
     */
    protected function createUser(string $provider, array $profile, string $email, ?string $referralCode): User
    {
        $name = trim((string) ($profile['name'] ?: Str::before($email, '@')));
        $first = Str::contains($name, ' ') ? Str::before($name, ' ') : $name;
        $last = Str::contains($name, ' ') ? Str::after($name, ' ') : '';

        $referrer = $referralCode
            ? User::query()->where('referral_code', $referralCode)->first()
            : null;

        $ownCode = strtoupper(Str::random(8));
        while (User::query()->where('referral_code', $ownCode)->exists()) {
            $ownCode = strtoupper(Str::random(8));
        }

        $user = User::query()->create([
            'name' => $name,
            'first_name' => $first,
            'last_name' => $last,
            'email' => $email,
            'password' => Str::random(40),
            'lang' => app()->getLocale(),
            'country' => null,
            'referral_code' => $ownCode,
            'referred_by' => $referrer?->id,
            'provider' => $provider,
            'provider_id' => $profile['id'],
            'password_set_by_user' => false,
            'avatar' => $profile['avatar'],
            'email_verified_at' => $profile['email_verified'] ? now() : null,
        ]);

        $user->assignRole('client');

        if ($referrer) {
            Referral::query()->create([
                'referrer_id' => $referrer->id,
                'referred_id' => $user->id,
            ]);
            session()->forget('referral_code');
        }

        return $user;
    }

    /** @param  array<string, mixed>  $data */
    protected function normalizeGoogle(array $data): ?array
    {
        if (empty($data['sub'])) {
            return null;
        }

        return [
            'id' => (string) $data['sub'],
            'email' => $data['email'] ?? null,
            'name' => $data['name'] ?? null,
            'avatar' => $data['picture'] ?? null,
            'email_verified' => (bool) ($data['email_verified'] ?? false),
        ];
    }

    /** @param  array<string, mixed>  $data */
    protected function normalizeDiscord(array $data): ?array
    {
        if (empty($data['id'])) {
            return null;
        }

        $avatar = ! empty($data['avatar'])
            ? "https://cdn.discordapp.com/avatars/{$data['id']}/{$data['avatar']}.png"
            : null;

        return [
            'id' => (string) $data['id'],
            'email' => $data['email'] ?? null,
            'name' => $data['global_name'] ?? $data['username'] ?? null,
            'avatar' => $avatar,
            'email_verified' => (bool) ($data['verified'] ?? false),
        ];
    }
}
