<?php

namespace Tests\Feature;

use App\Models\EmailLog;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceExpiringReminderTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');

        $this->product = Product::query()->create([
            'slug' => 'basic', 'name' => ['ar' => 'ب', 'en' => 'Basic'],
            'server_type' => 'none', 'active' => true,
        ]);
        $this->product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        Mail::fake();
    }

    protected function makeService(int $expiresInDays): Service
    {
        return Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $this->product->id,
            'cycle' => 'monthly',
            'status' => Service::STATUS_ACTIVE,
            'server_type' => 'none',
            'expires_at' => now()->addDays($expiresInDays),
            'properties' => ['server_name' => 'My Server'],
        ]);
    }

    protected function expiringMailCount(): int
    {
        return EmailLog::query()->where('event', 'service.expiring')->count();
    }

    public function test_expiring_reminder_is_sent_once_per_expiry_despite_daily_runs(): void
    {
        $service = $this->makeService(1);

        $this->artisan('billing:renew')->assertSuccessful();
        $this->assertEquals(1, $this->expiringMailCount());

        $this->artisan('billing:renew')->assertSuccessful();
        $this->artisan('billing:renew')->assertSuccessful();
        $this->assertEquals(1, $this->expiringMailCount());

        $notifications = $service->fresh()->properties['notifications'] ?? [];
        $this->assertEquals($service->expires_at->toDateString(), $notifications['expiring_reminder_for'] ?? null);
        $this->assertEquals(today()->toDateString(), $notifications['expiring_reminded_at'] ?? null);

        // Existing service properties survive the stamp.
        $this->assertEquals('My Server', $service->fresh()->properties['server_name'] ?? null);
    }

    public function test_new_expiry_date_rearms_the_reminder(): void
    {
        $service = $this->makeService(1);

        $this->artisan('billing:renew')->assertSuccessful();
        $this->assertEquals(1, $this->expiringMailCount());

        // Renewal moved the expiry: the next run inside the new window reminds again.
        $service->update(['expires_at' => now()->addDays(2)]);

        $this->artisan('billing:renew')->assertSuccessful();
        $this->assertEquals(2, $this->expiringMailCount());
    }

    public function test_service_outside_the_window_is_not_reminded(): void
    {
        $this->makeService(30);

        $this->artisan('billing:renew')->assertSuccessful();

        $this->assertEquals(0, $this->expiringMailCount());
    }
}
