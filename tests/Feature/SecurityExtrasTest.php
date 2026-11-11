<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecurityExtrasTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'client'] as $role) {
            Role::findOrCreate($role);
        }

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');
    }

    protected function enableTwoFactor(): User
    {
        $user = $this->client->fresh();
        $secret = (new Google2FA)->generateSecretKey();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => ['RECOV12345'],
        ])->save();

        return $user->fresh();
    }

    public function test_full_two_factor_flow(): void
    {
        // Setup page issues a secret + QR.
        $html = $this->actingAs($this->client)->get(route('two-factor.setup'))->assertOk()->getContent();
        $this->assertStringContainsString('6-digit code', $html);

        $secret = $this->client->fresh()->two_factor_secret;
        $code = (new Google2FA)->getCurrentOtp($secret);

        // Confirm enables 2FA and shows recovery codes once.
        $response = $this->actingAs($this->client)->post(route('two-factor.confirm'), ['code' => $code]);
        $response->assertOk();
        $this->assertTrue($this->client->fresh()->hasTwoFactor());

        // Password login now diverts to the challenge, staying guest.
        $this->post(route('logout'));
        $this->post(route('login'), ['email' => 'client@test.com', 'password' => 'password'])
            ->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        // Challenge with TOTP logs in.
        $code = (new Google2FA)->getCurrentOtp($this->client->fresh()->two_factor_secret);
        $this->post(route('two-factor.verify'), ['code' => $code])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();

        // Login history recorded.
        $this->assertGreaterThanOrEqual(1, $this->client->logins()->count());
    }

    public function test_recovery_code_works_once(): void
    {
        $this->enableTwoFactor();
        $this->post(route('login'), ['email' => 'client@test.com', 'password' => 'password'])
            ->assertRedirect(route('two-factor.challenge'));

        $this->post(route('two-factor.verify'), ['code' => 'RECOV12345'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->assertNotContains('RECOV12345', $this->client->fresh()->two_factor_recovery_codes ?? []);

        // Second use fails.
        $this->post(route('logout'));
        $this->post(route('login'), ['email' => 'client@test.com', 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['code' => 'RECOV12345'])
            ->assertSessionHasErrors('code');
    }

    public function test_two_factor_cannot_be_confirmed_with_bad_code(): void
    {
        $this->actingAs($this->client)->get(route('two-factor.setup'))->assertOk();

        $this->actingAs($this->client)->post(route('two-factor.confirm'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertFalse($this->client->fresh()->hasTwoFactor());
    }

    public function test_disable_requires_password(): void
    {
        $this->enableTwoFactor();

        $this->actingAs($this->client)->post(route('two-factor.disable'), ['password' => 'password'])
            ->assertRedirect();
        $this->assertFalse($this->client->fresh()->hasTwoFactor());

        $this->enableTwoFactor();
        $this->actingAs($this->client)->post(route('two-factor.disable'), ['password' => 'wrong'])
            ->assertSessionHasErrors('password');
    }

    public function test_security_page_shows_history(): void
    {
        $this->actingAs($this->client)->get(route('security.index'))
            ->assertOk()
            ->assertSee('Recent logins', false);
    }

    public function test_turnstile_blocks_register_when_configured(): void
    {
        Setting::set('site.turnstile_secret', 'test-secret');

        Http::fake([
            'challenges.cloudflare.com/*' => Http::response(['success' => false], 200),
        ]);

        $this->post(route('register'), [
            'first_name' => 'B', 'last_name' => 'C', 'email' => 'bot@test.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('captcha');

        $this->assertNull(User::where('email', 'bot@test.com')->first());
    }
}
