<?php

namespace Tests\Feature;

use App\Mail\DevliopayMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class VerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');
    }

    protected function register(array $overrides = []): User
    {
        $this->post(route('register'), array_merge([
            'first_name' => 'New', 'last_name' => 'Guy', 'email' => 'new@test.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ], $overrides))->assertRedirect(route('verification.notice', ['email' => $overrides['email'] ?? 'new@test.com']));

        return User::where('email', $overrides['email'] ?? 'new@test.com')->firstOrFail();
    }

    public function test_full_verify_flow_logs_in_and_welcomes(): void
    {
        Mail::fake();
        $user = $this->register();
        $this->assertGuest();

        // Wrong code fails.
        $this->post(route('verification.verify'), [
            'email' => 'new@test.com', 'code' => '000000',
        ])->assertSessionHasErrors('code');
        $this->assertGuest();

        // Right code logs in and sends the welcome mail.
        $code = $user->fresh()->issueVerificationCode();

        $this->post(route('verification.verify'), [
            'email' => 'new@test.com', 'code' => $code,
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user->fresh());
        $this->assertNotNull($user->fresh()->email_verified_at);

        Mail::assertQueued(
            DevliopayMail::class, fn ($m) => $m->tag === 'WELCOME');
    }

    public function test_login_blocked_until_verified(): void
    {
        $user = $this->register();

        $this->post(route('login'), [
            'email' => 'new@test.com', 'password' => 'password123',
        ])->assertRedirect(route('verification.notice', ['email' => 'new@test.com']));

        $this->assertGuest();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_expired_code_rejected(): void
    {
        $user = $this->register();
        $code = $user->fresh()->issueVerificationCode();

        $user->forceFill(['email_code_expires_at' => now()->subMinute()])->save();

        $this->post(route('verification.verify'), [
            'email' => 'new@test.com', 'code' => $code,
        ])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_resend_issues_new_code(): void
    {
        Mail::fake();
        $this->register();

        $this->post(route('verification.resend'), ['email' => 'new@test.com'])
            ->assertRedirect();

        Mail::assertQueued(
            DevliopayMail::class, fn ($m) => $m->tag === 'VERIFY');
    }

    public function test_resend_never_reveals_unknown_email(): void
    {
        Mail::fake();

        $this->post(route('verification.resend'), ['email' => 'ghost@test.com'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        Mail::assertNothingSent();
    }

    public function test_password_reset_never_reveals_unknown_email(): void
    {
        $response = $this->post(route('password.email'), ['email' => 'ghost@test.com']);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
    }
}
