<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminTwoFactorResetTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $client;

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

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');
        $this->client->forceFill([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => ['CODE1'],
        ])->save();
    }

    public function test_admin_disables_two_factor_and_revokes_access(): void
    {
        $this->assertTrue($this->client->fresh()->hasTwoFactor());
        $this->client->createToken('probe');
        DB::table('sessions')->insert([
            'id' => 'sess-2fa-user', 'user_id' => $this->client->id,
            'ip_address' => '203.0.113.9', 'user_agent' => 'TestAgent',
            'payload' => '', 'last_activity' => now()->timestamp,
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.users.disable-2fa', $this->client))
            ->assertRedirect()
            ->assertSessionHas('status', 'Two-factor authentication disabled for this user.');

        $fresh = $this->client->fresh();
        $this->assertFalse($fresh->hasTwoFactor());
        $this->assertNull($fresh->two_factor_secret);
        $this->assertNull($fresh->two_factor_confirmed_at);
        $this->assertNull($fresh->two_factor_recovery_codes);
        $this->assertEquals(0, $fresh->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'sess-2fa-user']);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'user.two_factor_disabled',
            'subject_id' => $this->client->id,
        ]);
    }

    public function test_disable_rejected_when_two_factor_not_enabled(): void
    {
        $plain = User::query()->create([
            'name' => 'Plain', 'email' => 'plain@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $plain->assignRole('client');

        $this->actingAs($this->admin)
            ->post(route('admin.users.disable-2fa', $plain))
            ->assertSessionHasErrors('user');
    }

    public function test_support_cannot_disable_two_factor(): void
    {
        $support = User::query()->create([
            'name' => 'Support', 'email' => 'support@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $support->assignRole('support');

        $this->actingAs($support)
            ->post(route('admin.users.disable-2fa', $this->client))
            ->assertForbidden();

        $this->assertTrue($this->client->fresh()->hasTwoFactor());
    }

    public function test_show_page_button_only_for_two_factor_users(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.users.show', $this->client))
            ->assertOk()
            ->assertSee('Disable two-factor authentication');

        $plain = User::query()->create([
            'name' => 'Plain', 'email' => 'plain2@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $plain->assignRole('client');

        $this->actingAs($this->admin)
            ->get(route('admin.users.show', $plain))
            ->assertOk()
            ->assertDontSee('Disable two-factor authentication');
    }
}
