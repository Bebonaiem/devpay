<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        $user = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $user->assignRole('client');
    }

    public function test_login_and_logout_with_session(): void
    {
        $this->post(route('login'), [
            'email' => 'client@test.com', 'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs(User::where('email', 'client@test.com')->first());

        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_login_with_remember_me(): void
    {
        $response = $this->post(route('login'), [
            'email' => 'client@test.com', 'password' => 'password', 'remember' => true,
        ]);

        $response->assertRedirect();
        $this->assertAuthenticated();

        // Remember-me cookie is issued.
        $this->assertNotNull(
            collect($response->headers->getCookies())->first(fn ($c) => str_contains($c->getName(), 'remember'))
        );
    }

    public function test_login_rejects_bad_credentials(): void
    {
        $this->post(route('login'), [
            'email' => 'client@test.com', 'password' => 'wrong',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login'), [
                'email' => 'client@test.com', 'password' => 'wrong',
            ]);
        }

        $this->post(route('login'), [
            'email' => 'client@test.com', 'password' => 'wrong',
        ])->assertStatus(429);
    }

    public function test_verification_code_guessing_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('verification.verify'), [
                'email' => 'nobody@test.com', 'code' => '000000',
            ]);
        }

        $this->post(route('verification.verify'), [
            'email' => 'nobody@test.com', 'code' => '000000',
        ])->assertStatus(429);
    }

    public function test_register_uses_first_last_name_and_country_dropdown(): void
    {
        $this->post(route('register'), [
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'testuser@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'country' => 'EG',
        ])->assertRedirect();

        $user = User::where('email', 'testuser@example.com')->firstOrFail();
        $this->assertEquals('Test', $user->first_name);
        $this->assertEquals('User', $user->last_name);
        $this->assertEquals('Test User', $user->name);
        $this->assertEquals('EG', $user->country);

        $this->post(route('logout'));

        $this->post(route('register'), [
            'first_name' => 'X',
            'last_name' => 'Y',
            'email' => 'x@test.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'country' => 'XX',
        ])->assertSessionHasErrors('country');
    }
}
