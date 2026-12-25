<?php

namespace Tests\Feature;

use App\Models\GatewayInstance;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DoctorCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_doctor_passes_in_test_environment(): void
    {
        $this->artisan('billing:doctor')
            ->expectsOutputToContain('[OK] APP_KEY')
            ->expectsOutputToContain('Database')
            ->expectsOutputToContain('[WARN] Pterodactyl application key')
            ->assertExitCode(0);
    }

    public function test_doctor_json_output_is_machine_readable(): void
    {
        $exit = Artisan::call('billing:doctor --json');

        $this->assertEquals(0, $exit);

        $data = json_decode(Artisan::output(), true);
        $this->assertIsArray($data);
        $this->assertArrayHasKey('checks', $data);
        $this->assertArrayHasKey('summary', $data);
        $this->assertEquals(0, $data['summary']['fail']);
    }

    public function test_doctor_warns_when_queue_worker_looks_stuck(): void
    {
        config(['queue.default' => 'database']);

        DB::table('jobs')->insert([
            'queue' => 'default', 'payload' => '{}', 'attempts' => 0,
            'available_at' => now()->subMinutes(30)->timestamp,
            'created_at' => now()->subMinutes(30)->timestamp,
        ]);

        $this->artisan('billing:doctor')
            ->expectsOutputToContain('[WARN] Queue')
            ->assertExitCode(0);
    }

    public function test_doctor_reports_optional_integrations_and_warns_on_log_mail(): void
    {
        config(['mail.default' => 'log']);

        $this->artisan('billing:doctor')
            ->expectsOutputToContain('[WARN] Mail')
            ->expectsOutputToContain('[OK] PayPal')
            ->expectsOutputToContain('[OK] Social login')
            ->expectsOutputToContain('[OK] Chat notifications')
            ->expectsOutputToContain('[OK] Turnstile')
            ->assertExitCode(0);
    }

    public function test_doctor_warns_on_partial_or_broken_optional_config(): void
    {
        Setting::set('social.google_client_id', 'only-an-id');
        Setting::set('gateway.paypal.enabled', '1');
        Setting::set('notify.telegram_bot_token', 'only-a-token');
        Setting::set('site.turnstile_secret', 'only-a-secret');

        $this->artisan('billing:doctor')
            ->expectsOutputToContain('[WARN] Social login')
            ->expectsOutputToContain('[WARN] PayPal')
            ->expectsOutputToContain('[WARN] Chat notifications')
            ->expectsOutputToContain('[WARN] Turnstile')
            ->assertExitCode(0);
    }

    public function test_doctor_reads_instance_credentials_by_extension(): void
    {
        GatewayInstance::query()->create([
            'extension' => 'stripe', 'name' => 'Stripe', 'enabled' => true,
            'settings' => ['restricted_key' => 'rk_test_x'],
        ]);
        GatewayInstance::query()->create([
            'extension' => 'paypal', 'name' => 'PayPal', 'enabled' => true,
            'settings' => ['client_id' => 'id', 'client_secret' => 'secret'],
        ]);

        $this->artisan('billing:doctor')
            ->expectsOutputToContain('[OK] Stripe')
            ->expectsOutputToContain('[OK] PayPal')
            ->assertExitCode(0);
    }

    public function test_doctor_fails_hard_when_app_key_is_missing(): void
    {
        config(['app.key' => '']);

        $this->artisan('billing:doctor')
            ->expectsOutputToContain('[FAIL] APP_KEY')
            ->assertExitCode(1);
    }
}
