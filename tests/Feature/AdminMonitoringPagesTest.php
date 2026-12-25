<?php

namespace Tests\Feature;

use App\Models\CronRun;
use App\Models\EmailLog;
use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminMonitoringPagesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $support;

    protected User $client;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('admin');
        Role::findOrCreate('support');
        Role::findOrCreate('client');

        $this->admin = User::factory()->create(['email_verified_at' => now()]);
        $this->admin->assignRole('admin');

        $this->support = User::factory()->create(['email_verified_at' => now()]);
        $this->support->assignRole('support');

        $this->client = User::factory()->create(['email_verified_at' => now()]);
        $this->client->assignRole('client');
    }

    public function test_non_admins_cannot_access_new_system_pages(): void
    {
        foreach ([
            route('admin.email-logs.index'),
            route('admin.cron.index'),
            route('admin.api-keys.index'),
            route('admin.oauth-clients.index'),
        ] as $url) {
            $this->actingAs($this->support)->get($url)->assertForbidden();
        }
    }

    public function test_email_logs_page_filters_and_deletes(): void
    {
        $sent = EmailLog::query()->create([
            'user_id' => $this->client->id,
            'to_email' => 'alice@example.com',
            'subject' => 'Welcome Alice',
            'event' => 'user.welcome',
            'status' => 'sent',
        ]);

        $failed = EmailLog::query()->create([
            'user_id' => $this->client->id,
            'to_email' => 'bob@example.com',
            'subject' => 'Invoice failed',
            'event' => 'invoice.created',
            'status' => 'failed',
            'error' => 'SMTP timeout',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.email-logs.index', ['status' => 'failed', 'q' => 'SMTP']))
            ->assertOk()
            ->assertSee('bob@example.com')
            ->assertDontSee('alice@example.com');

        $this->actingAs($this->admin)
            ->delete(route('admin.email-logs.destroy', $sent))
            ->assertRedirect();

        $this->assertDatabaseMissing('email_logs', ['id' => $sent->id]);
        $this->assertDatabaseHas('email_logs', ['id' => $failed->id]);
    }

    public function test_cron_statistics_page_and_manual_run_allowlist(): void
    {
        CronRun::record('billing:renew', 'ok', 120);

        $this->actingAs($this->admin)
            ->get(route('admin.cron.index'))
            ->assertOk()
            ->assertSee('billing:suspend-expired')
            ->assertSee('billing:renew')
            ->assertSee('120 ms');

        $this->actingAs($this->admin)
            ->post(route('admin.cron.run'), ['command' => 'migrate:fresh'])
            ->assertSessionHasErrors('cron');

        $this->actingAs($this->admin)
            ->post(route('admin.cron.run'), ['command' => 'billing:terminate-expired'])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('cron_runs', ['command' => 'billing:terminate-expired', 'status' => 'ok']);
    }

    public function test_admin_api_keys_create_search_and_revoke(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.api-keys.store'), [
                'email' => $this->client->email,
                'name' => 'Bot Token Alpha',
                'abilities' => ['services:read', 'invoices:read'],
                'expires' => '30days',
            ])
            ->assertRedirect()
            ->assertSessionHas('api_key_once');

        $token = PersonalAccessToken::query()->where('name', 'Bot Token Alpha')->firstOrFail();

        $this->actingAs($this->admin)
            ->get(route('admin.api-keys.index', ['q' => 'Alpha']))
            ->assertOk()
            ->assertSee('Bot Token Alpha')
            ->assertSee($this->client->email);

        $this->actingAs($this->admin)
            ->delete(route('admin.api-keys.destroy', $token->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->id]);
    }

    public function test_admin_oauth_clients_create_rotate_and_revoke(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.oauth-clients.store'), [
                'email' => $this->client->email,
                'name' => 'External Sync',
                'abilities' => ['services:read'],
                'expires' => '90days',
            ])
            ->assertRedirect()
            ->assertSessionHas('oauth_client_once');

        $client = OAuthClient::query()->where('name', 'External Sync')->firstOrFail();
        $oldTokenId = $client->tokens()->firstOrFail()->id;

        $this->actingAs($this->admin)
            ->get(route('admin.oauth-clients.index', ['q' => $client->client_id]))
            ->assertOk()
            ->assertSee('External Sync');

        $this->actingAs($this->admin)
            ->post(route('admin.oauth-clients.rotate', $client))
            ->assertRedirect()
            ->assertSessionHas('oauth_client_once');

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $oldTokenId]);
        $this->assertSame(1, $client->fresh()->tokens()->count());

        $this->actingAs($this->admin)
            ->delete(route('admin.oauth-clients.destroy', $client))
            ->assertRedirect();

        $this->assertDatabaseMissing('oauth_clients', ['id' => $client->id]);
    }
}
