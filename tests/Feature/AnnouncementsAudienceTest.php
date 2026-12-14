<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AnnouncementsAudienceTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $client;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin');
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

        foreach ([
            ['For Everyone News', 'all'],
            ['Clients Only News', 'clients'],
            ['Staff Only Notice', 'staff'],
        ] as [$title, $audience]) {
            Announcement::query()->create([
                'title' => ['en' => $title, 'ar' => $title],
                'body' => ['en' => 'Body of '.$title],
                'type' => 'info',
                'audience' => $audience,
                'active' => true,
            ]);
        }
    }

    public function test_guests_only_see_public_announcements(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('For Everyone News')
            ->assertDontSee('Clients Only News')
            ->assertDontSee('Staff Only Notice');
    }

    public function test_clients_see_public_and_client_announcements(): void
    {
        $this->actingAs($this->client)
            ->get('/')
            ->assertOk()
            ->assertSee('For Everyone News')
            ->assertSee('Clients Only News')
            ->assertDontSee('Staff Only Notice');
    }

    public function test_admin_dashboard_shows_staff_announcements(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Staff Only Notice')
            ->assertSee('For Everyone News')
            ->assertDontSee('Clients Only News');
    }

    public function test_admin_can_create_scoped_announcement(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.announcements.store'), [
                'trans' => [
                    'en' => ['title' => 'Fresh Staff Memo', 'body' => 'Internal details'],
                    'ar' => ['title' => 'Fresh Staff Memo', 'body' => 'Internal details'],
                ],
                'type' => 'warning',
                'audience' => 'staff',
                'active' => 1,
            ])
            ->assertRedirect(route('admin.announcements.index'));

        $this->assertDatabaseHas('announcements', ['audience' => 'staff']);
    }

    public function test_invalid_audience_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.announcements.store'), [
                'trans' => [
                    'en' => ['title' => 'Bad Audience', 'body' => 'x'],
                    'ar' => ['title' => 'Bad Audience', 'body' => 'x'],
                ],
                'type' => 'info',
                'audience' => 'everyone',
                'active' => 1,
            ])
            ->assertSessionHasErrors('audience');
    }
}
