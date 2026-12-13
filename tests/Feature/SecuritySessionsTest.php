<?php

namespace Tests\Feature;

use App\Http\Controllers\SecurityController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecuritySessionsTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');
    }

    protected function insertSession(User $user, string $id, string $ip = '203.0.113.9'): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => $ip,
            'user_agent' => 'TestAgent/1.0',
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);
    }

    /** Laravel only accepts 40-char session ids; shorter ones are regenerated. */
    protected function currentSessionId(): string
    {
        return str_repeat('a', 40);
    }

    public function test_security_page_lists_sessions_and_marks_current_device(): void
    {
        $sid = $this->currentSessionId();
        $this->withCookies([config('session.cookie') => $sid]);
        $this->insertSession($this->client, $sid, '203.0.113.9');
        $this->insertSession($this->client, 'sess-other-device', '198.51.100.7');

        $this->actingAs($this->client)
            ->get(route('security.index'))
            ->assertOk()
            ->assertSee('203.0.113.9')
            ->assertSee('198.51.100.7')
            ->assertSee('This device');
    }

    public function test_revoking_another_session_deletes_it(): void
    {
        $this->insertSession($this->client, 'sess-to-revoke');

        $this->actingAs($this->client)
            ->post(route('security.sessions.revoke', 'sess-to-revoke'))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('sessions', ['id' => 'sess-to-revoke']);
    }

    public function test_current_session_cannot_be_revoked_here(): void
    {
        // Direct controller invocation: HTTP test clients rotate session
        // ids between requests, so pin the id on the store instead.
        $sid = $this->currentSessionId();
        $this->insertSession($this->client, $sid);

        $store = app('session.store');
        $store->setId($sid);

        $request = Request::create('/', 'POST');
        $request->setUserResolver(fn () => $this->client);
        $request->setLaravelSession($store);

        $response = (new SecurityController)->revokeSession($request, $sid);

        $this->assertEquals(302, $response->getStatusCode());
        $this->assertNotNull($response->getSession()?->get('errors'));
        $this->assertDatabaseHas('sessions', ['id' => $sid]);
    }

    public function test_cannot_revoke_another_users_session(): void
    {
        $other = User::query()->create([
            'name' => 'Other', 'email' => 'other@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $other->assignRole('client');
        $this->insertSession($other, 'sess-foreign');

        $this->actingAs($this->client)
            ->post(route('security.sessions.revoke', 'sess-foreign'))
            ->assertNotFound();

        $this->assertDatabaseHas('sessions', ['id' => 'sess-foreign']);
    }

    public function test_guests_cannot_revoke_sessions(): void
    {
        $this->insertSession($this->client, 'sess-guest');

        $this->post(route('security.sessions.revoke', 'sess-guest'))
            ->assertRedirect(route('login'));

        $this->assertDatabaseHas('sessions', ['id' => 'sess-guest']);
    }
}
