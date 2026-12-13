<?php

namespace Tests\Feature;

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

    public function test_doctor_fails_hard_when_app_key_is_missing(): void
    {
        config(['app.key' => '']);

        $this->artisan('billing:doctor')
            ->expectsOutputToContain('[FAIL] APP_KEY')
            ->assertExitCode(1);
    }
}
