<?php

namespace Tests\Feature;

use App\Mail\DevliopayMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecurityEmailChangeTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'old@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');
    }

    public function test_email_change_requires_password_and_reverifies(): void
    {
        Mail::fake();

        $this->actingAs($this->client)
            ->post(route('security.email.update'), [
                'email' => 'new@test.com',
                'current_password' => 'password',
            ])
            ->assertRedirect(route('verification.notice', ['email' => 'new@test.com']));

        $this->assertGuest();

        $fresh = $this->client->fresh();
        $this->assertEquals('new@test.com', $fresh->email);
        $this->assertNull($fresh->email_verified_at);

        Mail::assertQueued(
            DevliopayMail::class,
            fn ($m) => $m->tag === 'VERIFY' && $m->hasTo('new@test.com')
        );
    }

    public function test_wrong_password_is_rejected_and_email_unchanged(): void
    {
        $this->actingAs($this->client)
            ->post(route('security.email.update'), [
                'email' => 'new@test.com',
                'current_password' => 'wrong-password',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertAuthenticatedAs($this->client);
        $this->assertEquals('old@test.com', $this->client->fresh()->email);
    }

    public function test_same_email_is_rejected(): void
    {
        $this->actingAs($this->client)
            ->post(route('security.email.update'), [
                'email' => 'old@test.com',
                'current_password' => 'password',
            ])
            ->assertSessionHasErrors('email');

        $this->assertAuthenticatedAs($this->client);
    }

    public function test_email_change_revokes_api_tokens(): void
    {
        $this->client->createToken('probe');

        $this->actingAs($this->client)
            ->post(route('security.email.update'), [
                'email' => 'new@test.com',
                'current_password' => 'password',
            ])
            ->assertRedirect();

        $this->assertEquals(0, $this->client->fresh()->tokens()->count());
    }
}
