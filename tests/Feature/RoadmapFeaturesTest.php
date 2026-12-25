<?php

namespace Tests\Feature;

use App\Mail\DevliopayMail;
use App\Models\ActivityLog;
use App\Models\InAppNotification;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceMember;
use App\Models\Ticket;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\ServerManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoadmapFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $support;

    protected User $client;

    protected User $teammate;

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

        $this->teammate = User::factory()->create(['email_verified_at' => now()]);
        $this->teammate->assignRole('client');
    }

    public function test_backups_page_lists_and_protects_filenames(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('backups/database-20261225-120000.sql', '-- sql dump');

        $this->actingAs($this->support)->get(route('admin.backups.index'))->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('admin.backups.index'))
            ->assertOk()
            ->assertSee('database-20261225-120000.sql');

        $this->actingAs($this->admin)
            ->get(route('admin.backups.download', '../.env'))
            ->assertNotFound();

        $this->actingAs($this->admin)
            ->delete(route('admin.backups.destroy', 'database-20261225-120000.sql'))
            ->assertRedirect();

        $this->assertFalse(Storage::disk('local')->exists('backups/database-20261225-120000.sql'));
    }

    public function test_activity_log_filters_by_action_and_search(): void
    {
        ActivityLog::query()->create(['actor_id' => $this->admin->id, 'action' => 'user.banned', 'ip' => '1.2.3.4', 'meta' => ['reason' => 'spam']]);
        ActivityLog::query()->create(['actor_id' => $this->admin->id, 'action' => 'product.created', 'ip' => '5.6.7.8', 'meta' => ['slug' => 'demo']]);

        $this->actingAs($this->admin)
            ->get(route('admin.logs.index', ['action' => 'user.banned', 'q' => 'spam']))
            ->assertOk()
            ->assertSee('1.2.3.4')
            ->assertDontSee('5.6.7.8');
    }

    public function test_ban_and_unban_user_blocks_login_and_clears_sessions(): void
    {
        DB::table('sessions')->insert([
            'id' => 'sess-ban-1',
            'user_id' => $this->client->id,
            'ip_address' => '1.2.3.4',
            'user_agent' => 'TestBrowser',
            'payload' => 'x',
            'last_activity' => time(),
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.users.ban', $this->client), ['reason' => 'Chargeback abuse'])
            ->assertRedirect();

        $this->assertTrue($this->client->fresh()->isBanned());
        $this->assertDatabaseMissing('sessions', ['id' => 'sess-ban-1']);

        auth()->logout();

        $this->post(route('login'), ['email' => $this->client->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->actingAs($this->admin)
            ->post(route('admin.users.unban', $this->client))
            ->assertRedirect();

        $this->assertFalse($this->client->fresh()->isBanned());
    }

    public function test_admin_sessions_and_mass_mail_work(): void
    {
        Mail::fake();
        config(['session.driver' => 'database']);

        DB::table('sessions')->insert([
            'id' => 'sess-view-1',
            'user_id' => $this->client->id,
            'ip_address' => '9.9.9.9',
            'user_agent' => 'QA Agent',
            'payload' => 'x',
            'last_activity' => time(),
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.sessions.index'))
            ->assertOk()
            ->assertSee('9.9.9.9');

        $this->actingAs($this->admin)
            ->delete(route('admin.sessions.destroy', 'sess-view-1'))
            ->assertRedirect();
        $this->assertDatabaseMissing('sessions', ['id' => 'sess-view-1']);

        $this->actingAs($this->admin)
            ->post(route('admin.mass-mail.send'), [
                'audience' => 'all_verified',
                'subject' => 'Maintenance Friday',
                'title' => 'Heads up',
                'body' => 'Short reboot window.',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        Mail::assertQueued(DevliopayMail::class);
    }

    public function test_ticket_assign_filter_search_sla_and_csat(): void
    {
        $ticket = Ticket::query()->create([
            'user_id' => $this->client->id,
            'subject' => 'Need help',
            'department' => 'technical',
            'priority' => 'high',
            'status' => 'open',
        ]);
        $ticket->replies()->create([
            'user_id' => $this->client->id,
            'message' => 'MagicNeedleWord inside reply body',
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.tickets.assign', $ticket), ['assigned_to' => $this->support->id])
            ->assertRedirect();
        $this->assertSame($this->support->id, $ticket->fresh()->assigned_to);

        $this->actingAs($this->support)
            ->get(route('admin.tickets.index', ['q' => 'MagicNeedleWord', 'assigned_to' => (string) $this->support->id]))
            ->assertOk()
            ->assertSee('Need help');

        $this->actingAs($this->support)
            ->post(route('admin.tickets.reply', $ticket), ['message' => 'Fixed now'])
            ->assertRedirect();
        $this->assertNotNull($ticket->fresh()->first_staff_reply_at);

        $this->actingAs($this->support)->post(route('admin.tickets.close', $ticket));
        $this->assertNotNull($ticket->fresh()->closed_at);

        $this->actingAs($this->client)
            ->post(route('tickets.rate', $ticket), ['rating' => 5, 'comment' => 'Super fast!'])
            ->assertRedirect();
        $this->assertSame(5, $ticket->fresh()->csat_rating);
    }

    public function test_in_app_bell_and_customer_chat_alerts(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $this->actingAs($this->client)
            ->post(route('notifications.channels'), [
                'discord_webhook_url' => 'https://discord.com/api/webhooks/123/abc',
                'discord_alerts_enabled' => '1',
            ])
            ->assertRedirect();

        app(NotificationService::class)->send('user.welcome', $this->client->fresh());

        $notif = InAppNotification::query()->where('user_id', $this->client->id)->first();
        $this->assertNotNull($notif);
        Http::assertSent(fn ($req) => $req->url() === 'https://discord.com/api/webhooks/123/abc');

        $this->actingAs($this->client)
            ->post(route('notifications.read', $notif))
            ->assertRedirect();
        $this->assertNotNull($notif->fresh()->read_at);
    }

    public function test_service_sub_users_can_view_only_when_invited(): void
    {
        $product = Product::query()->create([
            'slug' => 'team-plan',
            'name' => ['en' => 'Team Plan'],
            'server_type' => 'none',
            'active' => true,
        ]);

        $service = Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $product->id,
            'cycle' => 'monthly',
            'currency' => 'USD',
            'status' => Service::STATUS_ACTIVE,
            'server_type' => 'none',
            'expires_at' => now()->addMonth(),
        ]);

        $this->actingAs($this->teammate)->get(route('services.show', $service))->assertForbidden();

        $this->actingAs($this->client)
            ->post(route('services.members.store', $service), [
                'email' => $this->teammate->email,
                'permissions' => ['view', 'power'],
            ])
            ->assertRedirect();

        $this->actingAs($this->teammate)->get(route('services.show', $service))->assertOk();

        $member = ServiceMember::query()->where('service_id', $service->id)->firstOrFail();
        $this->actingAs($this->client)
            ->delete(route('services.members.destroy', [$service, $member]))
            ->assertRedirect();

        $this->actingAs($this->teammate)->get(route('services.show', $service))->assertForbidden();
    }

    public function test_new_server_drivers_are_discovered(): void
    {
        $slugs = app(ServerManager::class)->all()->pluck('slug');

        $this->assertContains('proxmox', $slugs);
        $this->assertContains('cpanel', $slugs);
        $this->assertContains('virtualizor', $slugs);
    }

    public function test_themes_search_developer_docs_and_importer(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.themes.index', ['q' => 'default']))
            ->assertOk()
            ->assertSee('default');

        $this->actingAs($this->admin)
            ->get(route('admin.developer-docs.index'))
            ->assertOk()
            ->assertSee('extension:create');

        $csv = "email,first_name,last_name,country\nimported1@example.com,Jane,Doe,US\nbad-email,X,Y,ZZ\n";
        $file = UploadedFile::fake()->createWithContent('clients.csv', $csv);

        $this->actingAs($this->admin)
            ->post(route('admin.importer.import'), [
                'source' => 'whmcs',
                'entity' => 'users',
                'file' => $file,
                'dry_run' => '1',
            ])
            ->assertRedirect();
        $this->assertDatabaseMissing('users', ['email' => 'imported1@example.com']);

        $file2 = UploadedFile::fake()->createWithContent('clients.csv', $csv);
        $this->actingAs($this->admin)
            ->post(route('admin.importer.import'), [
                'source' => 'whmcs',
                'entity' => 'users',
                'file' => $file2,
            ])
            ->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'imported1@example.com']);
    }
}
