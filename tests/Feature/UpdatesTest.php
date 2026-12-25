<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\UpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UpdatesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $support;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('admin');
        Role::findOrCreate('support');

        $this->admin = User::factory()->create(['email_verified_at' => now()]);
        $this->admin->assignRole('admin');

        $this->support = User::factory()->create(['email_verified_at' => now()]);
        $this->support->assignRole('support');

        Cache::forget(UpdateService::CACHE_KEY);
    }

    public function test_only_admins_can_access_updates_page(): void
    {
        Http::fake([
            'api.github.com/*' => Http::response([
                'tag_name' => 'v1.0.0',
                'name' => 'Devliopay v1.0.0',
                'body' => 'Initial release',
                'html_url' => 'https://github.com/Bebonaiem/devpay/releases/tag/v1.0.0',
                'zipball_url' => 'https://api.github.com/repos/Bebonaiem/devpay/zipball/v1.0.0',
                'published_at' => now()->toIso8601String(),
            ], 200),
        ]);

        $this->actingAs($this->support)->get(route('admin.updates.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.updates.index'))
            ->assertOk()
            ->assertSee('v1.0.0');
    }

    public function test_check_detects_newer_github_release(): void
    {
        config(['devliopay.version' => '1.0.0']);

        Http::fake([
            'api.github.com/*' => Http::response([
                'tag_name' => 'v1.2.0',
                'name' => 'Devliopay v1.2.0',
                'body' => 'New awesome features',
                'html_url' => 'https://github.com/Bebonaiem/devpay/releases/tag/v1.2.0',
                'zipball_url' => 'https://api.github.com/repos/Bebonaiem/devpay/zipball/v1.2.0',
                'published_at' => now()->toIso8601String(),
            ], 200),
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.updates.check'))
            ->assertRedirect()
            ->assertSessionHas('status', __('Update available: v:version', ['version' => '1.2.0']));

        $this->actingAs($this->admin)
            ->get(route('admin.updates.index'))
            ->assertOk()
            ->assertSee('v1.2.0')
            ->assertSee('New awesome features')
            ->assertSee(__('Update to :tag', ['tag' => 'v1.2.0']));
    }

    public function test_apply_rejects_untrusted_download_url(): void
    {
        config(['devliopay.version' => '1.0.0']);

        Http::fake([
            'api.github.com/*' => Http::response([
                'tag_name' => 'v1.2.0',
                'name' => 'Bad release',
                'zipball_url' => 'https://evil.example.com/payload.zip',
            ], 200),
        ]);

        $result = app(UpdateService::class)->apply(createBackup: false, runComposer: false);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('untrusted', strtolower((string) $result['error']));
    }

    public function test_apply_copies_release_files_and_protects_env_storage_and_sqlite(): void
    {
        $tempRoot = storage_path('framework/testing/updater-sandbox-'.uniqid());
        $srcDir = $tempRoot.'/src';
        $destDir = $tempRoot.'/dest';

        File::ensureDirectoryExists($srcDir.'/app');
        File::ensureDirectoryExists($srcDir.'/storage/logs');
        File::ensureDirectoryExists($srcDir.'/database');
        File::ensureDirectoryExists($destDir.'/app');
        File::ensureDirectoryExists($destDir.'/storage/logs');
        File::ensureDirectoryExists($destDir.'/database');
        File::ensureDirectoryExists($destDir.'/themes/custom');

        File::put($srcDir.'/artisan', '<?php');
        File::put($srcDir.'/composer.json', '{}');
        File::put($srcDir.'/.env', 'SHOULD_NOT_OVERWRITE=1');
        File::put($srcDir.'/storage/logs/laravel.log', 'bad');
        File::put($srcDir.'/database/database.sqlite', 'bad-db');
        File::put($srcDir.'/app/updated.txt', 'new-content');

        File::put($destDir.'/.env', 'KEEP_ME=1');
        File::put($destDir.'/storage/logs/laravel.log', 'keep-log');
        File::put($destDir.'/database/database.sqlite', 'keep-db');
        File::put($destDir.'/themes/custom/theme.json', '{"name":"Custom"}');

        $service = new class extends UpdateService
        {
            public function copyFiles(string $src, string $dest): int
            {
                return $this->copyReleaseFiles($src, $dest);
            }
        };

        $copied = $service->copyFiles($srcDir, $destDir);

        $this->assertGreaterThan(0, $copied);
        $this->assertSame('new-content', File::get($destDir.'/app/updated.txt'));
        $this->assertSame('KEEP_ME=1', File::get($destDir.'/.env'));
        $this->assertSame('keep-log', File::get($destDir.'/storage/logs/laravel.log'));
        $this->assertSame('keep-db', File::get($destDir.'/database/database.sqlite'));
        $this->assertSame('{"name":"Custom"}', File::get($destDir.'/themes/custom/theme.json'));

        File::deleteDirectory($tempRoot);
        config(['devliopay.version' => '1.0.0']);
        $this->assertSame('1.0.0', app(UpdateService::class)->currentVersion());
        Setting::set('system.version', '1.2.3');
        $this->assertSame('1.2.3', app(UpdateService::class)->currentVersion());
    }
}
