<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OpsVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin');
        Role::findOrCreate('client');

        Currency::query()->create(['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'rate' => 1, 'active' => true, 'is_default' => true]);
        Currency::query()->create(['code' => 'EGP', 'name' => 'Egyptian Pound', 'symbol' => 'E£', 'rate' => 48, 'active' => true]);

        $this->admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole('admin');
    }

    public function test_users_index_shows_all_currency_balances(): void
    {
        $client = User::query()->create([
            'name' => 'Rich', 'email' => 'rich@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $client->assignRole('client');

        $wallet = app(WalletService::class);
        $wallet->credit($client, 100, WalletTransaction::REASON_TOPUP, null, 'USD');
        $wallet->credit($client, 4800, WalletTransaction::REASON_TOPUP, null, 'EGP');

        $this->actingAs($this->admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('rich@test.com')
            ->assertSee('4,800 EGP')
            ->assertSee('100 USD');
    }

    public function test_health_page_reports_disk_space(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.health.index'))
            ->assertOk()
            ->assertSee('Disk space')
            ->assertSee('GB free');
    }

    public function test_health_page_flags_a_stuck_queue(): void
    {
        config(['queue.default' => 'database']);

        DB::table('jobs')->insert([
            'queue' => 'default', 'payload' => '{}', 'attempts' => 0,
            'available_at' => now()->subMinutes(30)->timestamp,
            'created_at' => now()->subMinutes(30)->timestamp,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.health.index'))
            ->assertOk()
            ->assertSee('queue worker may be down');
    }
}
