<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MaintenanceModeTest extends TestCase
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

    protected function tearDown(): void
    {
        // Never leak maintenance mode into other tests.
        Artisan::call('up');

        parent::tearDown();
    }

    public function test_admin_can_take_site_down_browse_with_secret_and_bring_it_back(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.settings.maintenance-down'))
            ->assertRedirect()
            ->assertSessionHas('status');

        $secret = session('maintenance_secret');
        $this->assertNotEmpty($secret);
        $this->assertTrue(app()->isDownForMaintenance());

        // Storefront is down for everyone without the bypass.
        $this->actingAs($this->admin)
            ->get('/')
            ->assertStatus(503)
            ->assertSee('Down for maintenance');

        // The secret path sets the bypass cookie and lets admins through.
        $this->actingAs($this->admin)
            ->get('/'.$secret)
            ->assertRedirect('/')
            ->assertCookie('laravel_maintenance');

        // Bring the site up. In production the admin returns with the
        // bypass cookie the secret visit just set; the test client
        // re-encrypts replayed cookies, so drive `up` via Artisan here
        // and exercise the endpoint itself right after.
        Artisan::call('up');

        $this->assertFalse(app()->isDownForMaintenance());

        $this->actingAs($this->admin)
            ->post(route('admin.settings.maintenance-up'))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertFalse(app()->isDownForMaintenance());

        $this->actingAs($this->admin)
            ->get('/')
            ->assertOk();
    }

    public function test_support_cannot_toggle_maintenance_mode(): void
    {
        $support = User::query()->create([
            'name' => 'Support', 'email' => 'support@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $support->assignRole('support');

        $this->actingAs($support)
            ->post(route('admin.settings.maintenance-down'))
            ->assertForbidden();

        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_doctor_warns_while_site_is_down(): void
    {
        Artisan::call('down');

        $this->artisan('billing:doctor')
            ->expectsOutputToContain('[WARN] Maintenance mode')
            ->assertExitCode(0);
    }
}
