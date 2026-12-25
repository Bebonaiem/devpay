<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ClientIpTest extends TestCase
{
    use RefreshDatabase;

    // A Cloudflare edge IP (inside 172.64.0.0/13).
    protected const CF_EDGE = '172.64.0.10';

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ])->assignRole('client');
    }

    /** @param array<string, string> $server */
    protected function attemptLogin(string $email, array $server = []): TestResponse
    {
        return $this->call('POST', route('login'), [
            'email' => $email, 'password' => 'wrong',
        ], [], [], $server);
    }

    protected function cfServer(string $forwardedFor): array
    {
        return ['REMOTE_ADDR' => self::CF_EDGE, 'HTTP_X_FORWARDED_FOR' => $forwardedFor];
    }

    public function test_rate_limit_uses_real_ip_behind_cloudflare(): void
    {
        // Exhaust the bucket for client 9.9.9.9 arriving via Cloudflare.
        for ($i = 0; $i < 5; $i++) {
            $this->attemptLogin('client@test.com', $this->cfServer('9.9.9.9'));
        }
        $this->attemptLogin('client@test.com', $this->cfServer('9.9.9.9'))->assertStatus(429);

        // A different client behind the same edge node is NOT blocked
        // (proves we keyed on the real IP, not the Cloudflare IP).
        $this->attemptLogin('other@test.com', $this->cfServer('8.8.8.8'))->assertStatus(302);
    }

    public function test_spoofed_forwarded_header_is_ignored(): void
    {
        // Exhaust bucket for 9.9.9.9.
        for ($i = 0; $i < 5; $i++) {
            $this->attemptLogin('client@test.com', $this->cfServer('9.9.9.9'));
        }

        // Attacker prepends a fake IP; Cloudflare appends the real one.
        // Resolution must land on 9.9.9.9 (still blocked)...
        $this->attemptLogin('client@test.com', $this->cfServer('1.1.1.1, 9.9.9.9'))->assertStatus(429);

        // ...while the fake IP alone has a fresh bucket.
        $this->attemptLogin('client@test.com', $this->cfServer('1.1.1.1'))->assertStatus(302);
    }
}
