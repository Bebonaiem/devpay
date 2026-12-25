<?php

namespace Tests\Feature;

use App\Jobs\DeliverChannelNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FailedJobsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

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
    }

    protected function seedFailed(array $overrides = []): int
    {
        return (int) DB::table('failed_jobs')->insertGetId(array_merge([
            'uuid' => (string) Str::uuid(),
            'connection' => 'sync',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\ProbeJob']),
            'exception' => "RuntimeException: BoomCustomError happened\n#0 /probe.php(1)",
            'failed_at' => now(),
        ], $overrides));
    }

    public function test_admin_lists_failed_jobs(): void
    {
        $this->seedFailed();

        $this->actingAs($this->admin)
            ->get(route('admin.failed-jobs.index'))
            ->assertOk()
            ->assertSee('ProbeJob')
            ->assertSee('BoomCustomError');
    }

    public function test_empty_state_when_queue_is_healthy(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.failed-jobs.index'))
            ->assertOk()
            ->assertSee('No failed jobs');
    }

    public function test_forget_deletes_the_failed_row(): void
    {
        $id = $this->seedFailed();

        $this->actingAs($this->admin)
            ->delete(route('admin.failed-jobs.destroy', $id))
            ->assertRedirect();

        $this->assertDatabaseMissing('failed_jobs', ['id' => $id]);
    }

    public function test_retry_requeues_and_deletes_the_failed_row(): void
    {
        Http::fake();

        $job = new DeliverChannelNotification('discord', 'https://discord.test/hook', '', 'probe');
        $payload = json_encode([
            'uuid' => (string) Str::uuid(),
            'displayName' => DeliverChannelNotification::class,
            'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
            'maxTries' => null,
            'maxExceptions' => null,
            'failOnTimeout' => false,
            'backoff' => null,
            'timeout' => null,
            'retryUntil' => null,
            'data' => [
                'commandName' => DeliverChannelNotification::class,
                'command' => serialize($job),
            ],
        ]);

        $id = $this->seedFailed(['payload' => $payload]);

        $this->actingAs($this->admin)
            ->post(route('admin.failed-jobs.retry', $id))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('failed_jobs', ['id' => $id]);
    }

    public function test_support_role_cannot_access_failed_jobs(): void
    {
        $id = $this->seedFailed();

        $support = User::query()->create([
            'name' => 'Support', 'email' => 'support@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $support->assignRole('support');

        $this->actingAs($support)
            ->get(route('admin.failed-jobs.index'))
            ->assertForbidden();

        $this->actingAs($support)
            ->delete(route('admin.failed-jobs.destroy', $id))
            ->assertForbidden();

        $this->assertDatabaseHas('failed_jobs', ['id' => $id]);
    }

    public function test_sidebar_badge_counts_failed_jobs(): void
    {
        $this->seedFailed();
        $this->seedFailed();

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('<span class="nav-badge">2</span>', false);
    }
}
