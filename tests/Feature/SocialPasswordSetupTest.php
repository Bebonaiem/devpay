<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SocialPasswordSetupTest extends TestCase
{
    use RefreshDatabase;

    protected User $social;

    protected User $normal;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        $this->social = User::query()->create([
            'name' => 'Social User', 'email' => 'social@test.com', 'password' => 'unknown-random-password',
            'provider' => 'google', 'provider_id' => 'g-social-1', 'password_set_by_user' => false,
            'email_verified_at' => now(),
        ]);
        $this->social->assignRole('client');

        $this->normal = User::query()->create([
            'name' => 'Normal User', 'email' => 'normal@test.com', 'password' => 'password',
            'password_set_by_user' => true,
            'email_verified_at' => now(),
        ]);
        $this->normal->assignRole('client');
    }

    public function test_social_user_can_set_first_password_without_current(): void
    {
        $this->social->createToken('probe');

        $this->actingAs($this->social)
            ->put(route('profile.password'), [
                'password' => 'newpassword123',
                'password_confirmation' => 'newpassword123',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $fresh = $this->social->fresh();
        $this->assertTrue(Hash::check('newpassword123', $fresh->password));
        $this->assertTrue($fresh->password_set_by_user);
        $this->assertEquals(0, $fresh->tokens()->count());
    }

    public function test_second_password_change_requires_current_password(): void
    {
        $this->social->forceFill(['password' => Hash::make('knownpassword1'), 'password_set_by_user' => true])->save();

        $this->actingAs($this->social)
            ->put(route('profile.password'), [
                'password' => 'anotherpassword1',
                'password_confirmation' => 'anotherpassword1',
            ])
            ->assertSessionHasErrors('current_password');
    }

    public function test_password_users_still_require_current_password(): void
    {
        $this->actingAs($this->normal)
            ->put(route('profile.password'), [
                'password' => 'newpassword123',
                'password_confirmation' => 'newpassword123',
            ])
            ->assertSessionHasErrors('current_password');
    }

    public function test_social_user_can_change_email_without_current_password(): void
    {
        Mail::fake();

        $this->actingAs($this->social)
            ->post(route('security.email.update'), ['email' => 'social-new@test.com'])
            ->assertRedirect(route('verification.notice', ['email' => 'social-new@test.com']));

        $this->assertEquals('social-new@test.com', $this->social->fresh()->email);
    }

    public function test_password_reset_marks_password_as_user_set(): void
    {
        $token = Password::broker()->createToken($this->social);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'social@test.com',
            'password' => 'resetpassword123',
            'password_confirmation' => 'resetpassword123',
        ])->assertRedirect(route('login'));

        $fresh = $this->social->fresh();
        $this->assertTrue($fresh->password_set_by_user);
        $this->assertTrue(Hash::check('resetpassword123', $fresh->password));
        $this->assertFalse($fresh->canSkipPasswordConfirmation());
    }
}
