<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AnnouncementsDismissTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected User $other;

    protected Announcement $announcement;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        $make = function (string $name, string $email) {
            $user = User::query()->create([
                'name' => $name, 'email' => $email, 'password' => 'password',
                'email_verified_at' => now(),
            ]);
            $user->assignRole('client');

            return $user;
        };

        $this->client = $make('Client', 'client@test.com');
        $this->other = $make('Other', 'other@test.com');

        $this->announcement = Announcement::query()->create([
            'title' => ['en' => 'Scheduled Maintenance Window', 'ar' => 'نافذة صيانة مجدولة'],
            'body' => ['en' => 'Sunday 02:00 UTC'],
            'type' => 'info',
            'audience' => 'all',
            'active' => true,
        ]);
    }

    public function test_dismissed_announcement_stays_gone_for_that_user_only(): void
    {
        $this->actingAs($this->client)
            ->get('/')
            ->assertOk()
            ->assertSee('Scheduled Maintenance Window');

        $this->actingAs($this->client)
            ->post(route('announcements.dismiss', $this->announcement))
            ->assertRedirect();

        $this->assertDatabaseHas('announcement_user', [
            'announcement_id' => $this->announcement->id,
            'user_id' => $this->client->id,
        ]);

        // Gone for the dismissing user on reload...
        $this->actingAs($this->client)
            ->get('/')
            ->assertOk()
            ->assertDontSee('Scheduled Maintenance Window');

        // ...but still visible to everyone else.
        $this->actingAs($this->other)
            ->get('/')
            ->assertOk()
            ->assertSee('Scheduled Maintenance Window');

        $this->get('/logout');
        $this->get('/')
            ->assertOk()
            ->assertSee('Scheduled Maintenance Window');
    }

    public function test_admin_announcements_index_shows_dismissal_count(): void
    {
        Role::findOrCreate('admin');
        $admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $admin->assignRole('admin');

        $this->actingAs($this->client)
            ->post(route('announcements.dismiss', $this->announcement))
            ->assertRedirect();

        $this->actingAs($admin)
            ->get(route('admin.announcements.index'))
            ->assertOk()
            ->assertSee('Dismissals')
            ->assertSee('>1<', false);
    }

    public function test_guests_cannot_persist_a_dismissal(): void
    {
        $this->post(route('announcements.dismiss', $this->announcement))
            ->assertRedirect(route('login'));

        $this->assertDatabaseMissing('announcement_user', ['announcement_id' => $this->announcement->id]);
    }

    public function test_double_dismiss_is_idempotent(): void
    {
        $this->actingAs($this->client)
            ->post(route('announcements.dismiss', $this->announcement))
            ->assertRedirect();

        $this->actingAs($this->client)
            ->post(route('announcements.dismiss', $this->announcement))
            ->assertRedirect();

        $this->assertEquals(1, $this->announcement->dismissedBy()->whereKey($this->client->id)->count());
    }
}
