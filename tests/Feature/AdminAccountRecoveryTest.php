<?php

namespace Tests\Feature;

use App\Mail\DevliopayMail;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminAccountRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $unverified;

    protected User $verified;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin');
        Role::findOrCreate('support');
        Role::findOrCreate('client');

        $this->admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole('admin');

        $this->unverified = User::query()->create([
            'name' => 'Unverified', 'email' => 'unverified@test.com', 'password' => 'password',
        ]);
        $this->unverified->assignRole('client');

        $this->verified = User::query()->create([
            'name' => 'Verified', 'email' => 'verified@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->verified->assignRole('client');
    }

    public function test_admin_can_resend_verification_email(): void
    {
        Mail::fake();

        $this->actingAs($this->admin)
            ->post(route('admin.users.resend-verification', $this->unverified))
            ->assertRedirect()
            ->assertSessionHas('status', 'Verification email sent.');

        Mail::assertQueued(
            DevliopayMail::class,
            fn ($m) => $m->tag === 'VERIFY' && $m->hasTo('unverified@test.com')
        );

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'user.verification_resent',
            'subject_id' => $this->unverified->id,
        ]);
    }

    public function test_resend_verification_rejected_for_verified_user(): void
    {
        Mail::fake();

        $this->actingAs($this->admin)
            ->post(route('admin.users.resend-verification', $this->verified))
            ->assertSessionHasErrors('user');

        Mail::assertNothingQueued();
    }

    public function test_admin_can_send_password_reset_email(): void
    {
        Notification::fake();

        $this->actingAs($this->admin)
            ->post(route('admin.users.password-reset', $this->verified))
            ->assertRedirect()
            ->assertSessionHas('status', 'Password reset email sent.');

        Notification::assertSentTo($this->verified, ResetPassword::class);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'verified@test.com']);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'user.password_reset_sent',
            'subject_id' => $this->verified->id,
        ]);
    }

    public function test_support_cannot_use_recovery_actions(): void
    {
        $support = User::query()->create([
            'name' => 'Support', 'email' => 'support@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $support->assignRole('support');

        $this->actingAs($support)
            ->post(route('admin.users.resend-verification', $this->unverified))
            ->assertForbidden();

        $this->actingAs($support)
            ->post(route('admin.users.password-reset', $this->verified))
            ->assertForbidden();
    }

    public function test_user_page_shows_recovery_buttons_conditionally(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.users.show', $this->unverified))
            ->assertOk()
            ->assertSee('Resend verification email')
            ->assertSee('Send password reset email');

        $this->actingAs($this->admin)
            ->get(route('admin.users.show', $this->verified))
            ->assertOk()
            ->assertDontSee('Resend verification email')
            ->assertSee('Send password reset email');
    }
}
