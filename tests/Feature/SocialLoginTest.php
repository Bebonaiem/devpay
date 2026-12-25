<?php

namespace Tests\Feature;

use App\Models\Referral;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SocialLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');
        Role::findOrCreate('admin');

        Setting::set('social.google_client_id', 'google-id');
        Setting::set('social.google_client_secret', 'google-secret');
        Setting::set('social.discord_client_id', 'discord-id');
        Setting::set('social.discord_client_secret', 'discord-secret');
    }

    protected function fakeGoogle(array $profile): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'g-token'], 200),
            'openidconnect.googleapis.com/v1/userinfo' => Http::response($profile, 200),
        ]);
    }

    protected function fakeDiscord(array $profile): void
    {
        Http::fake([
            'discord.com/api/oauth2/token' => Http::response(['access_token' => 'd-token'], 200),
            'discord.com/api/users/@me' => Http::response($profile, 200),
        ]);
    }

    public function test_redirect_starts_provider_flow_with_state(): void
    {
        $response = $this->get(route('social.redirect', 'google'));

        $response->assertRedirect();
        $this->assertStringContainsString('accounts.google.com', $response->headers->get('Location'));
        $this->assertNotEmpty(session('social_state_google'));
    }

    public function test_google_callback_creates_verified_user_and_logs_in(): void
    {
        $this->fakeGoogle([
            'sub' => 'g-123', 'email' => 'gina@test.com', 'name' => 'Gina Lopez',
            'email_verified' => true, 'picture' => 'https://pic.test/g.png',
        ]);

        $this->withSession(['social_state_google' => 'state-1'])
            ->get(route('social.callback', 'google').'?code=abc&state=state-1')
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
        $user = User::query()->where('email', 'gina@test.com')->firstOrFail();
        $this->assertEquals('google', $user->provider);
        $this->assertEquals('g-123', $user->provider_id);
        $this->assertEquals('Gina', $user->first_name);
        $this->assertEquals('Lopez', $user->last_name);
        $this->assertEquals('https://pic.test/g.png', $user->avatar);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->hasRole('client'));
    }

    public function test_discord_callback_builds_avatar_url(): void
    {
        $this->fakeDiscord([
            'id' => '42', 'username' => 'discfan', 'global_name' => 'Disc Fan',
            'email' => 'fan@test.com', 'verified' => true, 'avatar' => 'abc123',
        ]);

        $this->withSession(['social_state_discord' => 'state-2'])
            ->get(route('social.callback', 'discord').'?code=xyz&state=state-2')
            ->assertRedirect(route('dashboard'));

        $user = User::query()->where('email', 'fan@test.com')->firstOrFail();
        $this->assertEquals('discord', $user->provider);
        $this->assertEquals('Disc Fan', $user->name);
        $this->assertEquals('https://cdn.discordapp.com/avatars/42/abc123.png', $user->avatar);
    }

    public function test_state_mismatch_is_rejected(): void
    {
        $this->fakeGoogle(['sub' => 'g-9', 'email' => 'x@test.com', 'email_verified' => true]);

        $this->withSession(['social_state_google' => 'expected'])
            ->get(route('social.callback', 'google').'?code=abc&state=forged')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('social');

        $this->assertGuest();
    }

    public function test_verified_email_links_existing_account(): void
    {
        $existing = User::query()->create([
            'name' => 'Existing User', 'email' => 'have@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $existing->assignRole('client');

        $this->fakeGoogle([
            'sub' => 'g-link', 'email' => 'have@test.com', 'name' => 'Have User', 'email_verified' => true,
        ]);

        $this->withSession(['social_state_google' => 's3'])
            ->get(route('social.callback', 'google').'?code=abc&state=s3')
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($existing);
        $this->assertEquals('g-link', $existing->fresh()->provider_id);
        $this->assertEquals(1, User::query()->where('email', 'have@test.com')->count());
    }

    public function test_unverified_email_cannot_take_over_existing_account(): void
    {
        User::query()->create([
            'name' => 'Victim', 'email' => 'victim@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);

        $this->fakeGoogle([
            'sub' => 'g-evil', 'email' => 'victim@test.com', 'name' => 'Evil', 'email_verified' => false,
        ]);

        $this->withSession(['social_state_google' => 's4'])
            ->get(route('social.callback', 'google').'?code=abc&state=s4')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('social');

        $this->assertGuest();
        $victim = User::query()->where('email', 'victim@test.com')->firstOrFail();
        $this->assertNull($victim->provider_id);
    }

    public function test_unverified_new_user_is_sent_to_verification(): void
    {
        Mail::fake();

        $this->fakeGoogle([
            'sub' => 'g-unv', 'email' => 'new@test.com', 'name' => 'New Person', 'email_verified' => false,
        ]);

        $this->withSession(['social_state_google' => 's5'])
            ->get(route('social.callback', 'google').'?code=abc&state=s5')
            ->assertRedirect(route('verification.notice', ['email' => 'new@test.com']));

        $this->assertGuest();
        $user = User::query()->where('email', 'new@test.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
    }

    public function test_referral_session_is_honored_on_signup(): void
    {
        $referrer = User::query()->create([
            'name' => 'Ref', 'email' => 'ref@test.com', 'password' => 'password',
            'referral_code' => 'SOCREF99', 'email_verified_at' => now(),
        ]);
        $referrer->assignRole('client');

        $this->fakeGoogle([
            'sub' => 'g-ref', 'email' => 'referred@test.com', 'name' => 'Referred User', 'email_verified' => true,
        ]);

        $this->withSession(['social_state_google' => 's6', 'referral_code' => 'SOCREF99'])
            ->get(route('social.callback', 'google').'?code=abc&state=s6')
            ->assertRedirect(route('dashboard'));

        $user = User::query()->where('email', 'referred@test.com')->firstOrFail();
        $this->assertEquals($referrer->id, $user->referred_by);
        $this->assertEquals(1, Referral::query()->where('referred_id', $user->id)->count());
    }

    public function test_disabled_provider_redirects_to_login_with_error(): void
    {
        Setting::set('social.google_client_id', null);
        Setting::set('social.google_client_secret', null);

        $this->get(route('social.redirect', 'google'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('social');

        $this->assertGuest();
    }

    public function test_login_page_shows_buttons_only_when_configured(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('Continue with Google');

        Setting::set('social.google_client_id', null);
        Setting::set('social.google_client_secret', null);
        Setting::flushCache();

        $this->get(route('login'))->assertOk()->assertDontSee('Continue with Google');
    }
}
