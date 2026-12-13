<?php

namespace Tests\Feature;

use App\Events\ServiceCreated;
use App\Models\Extension as ExtensionModel;
use App\Models\Service;
use App\Models\User;
use App\Services\ExtensionManager;
use App\Services\Extensions\UploadExtensionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExtensionsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected array $createdSlugs = [];

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin');

        $this->admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole('admin');
    }

    protected function tearDown(): void
    {
        foreach ($this->createdSlugs as $class) {
            File::deleteDirectory(base_path('extensions/Others/'.$class));
            ExtensionModel::query()->where('extension', strtolower($class))->delete();
        }

        parent::tearDown();
    }

    protected function probeCode(string $class, string $extra = ''): string
    {
        return <<<PHP
<?php

namespace Extensions\\Others\\{$class};

use App\\Classes\\Extension\\Extension;
use App\\Events\\ServiceCreated;
use Illuminate\\Support\\Facades\\Event;
use Illuminate\\Support\\Facades\\File;

class {$class} extends Extension
{
    public static bool \$booted = false;

    public static bool \$installed = false;

    public static array \$seen = [];

    public function boot(): void
    {
        static::\$booted = true;

        Event::listen(ServiceCreated::class, function (ServiceCreated \$event) {
            static::\$seen[] = \$event->service->id;
        });
    }

    public function installed(): void
    {
        static::\$installed = true;
        File::put(storage_path('app/probe-{$class}.txt'), 'installed');
    }
{$extra}}

PHP;
    }

    protected function writeProbeExtension(string $class): string
    {
        $dir = base_path('extensions/Others/'.$class);
        File::ensureDirectoryExists($dir);
        File::put($dir.'/'.$class.'.php', $this->probeCode($class));
        File::put($dir.'/config.json', json_encode([
            'slug' => strtolower($class),
            'name' => $class,
            'version' => '1.0.0',
            'author' => 'Tests',
            'class' => 'Extensions\\Others\\'.$class.'\\'.$class,
            'fields' => [],
        ]));
        $this->createdSlugs[] = $class;

        return $dir;
    }

    public function test_others_discovery_boot_and_event_listener(): void
    {
        $this->writeProbeExtension('ProbeBoot');
        ExtensionModel::query()->create([
            'type' => 'other', 'extension' => 'probeboot', 'name' => 'ProbeBoot', 'enabled' => true, 'settings' => [],
        ]);

        $manager = app(ExtensionManager::class);
        $this->assertTrue($manager->all()->contains('slug', 'probeboot'));

        $manager->bootEnabled();

        $fqcn = 'Extensions\\Others\\ProbeBoot\\ProbeBoot';
        $this->assertTrue($fqcn::$booted);

        $service = new Service;
        $service->id = 4242;
        event(new ServiceCreated($service));

        $this->assertContains(4242, $fqcn::$seen);
    }

    public function test_upload_zip_installs_other_extension(): void
    {
        $class = 'ProbeUpload';
        $this->createdSlugs[] = $class;

        $zipPath = storage_path('app/probe-upload.zip');
        File::ensureDirectoryExists(dirname($zipPath));
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        $zip->addFromString($class.'/'.$class.'.php', $this->probeCode($class));
        $zip->addFromString($class.'/config.json', json_encode([
            'slug' => 'probeupload',
            'name' => 'ProbeUpload',
            'version' => '1.0.0',
            'author' => 'Tests',
            'class' => 'Extensions\\Others\\ProbeUpload\\ProbeUpload',
            'fields' => [],
        ]));
        $zip->close();

        $result = app(UploadExtensionService::class)->handle($zipPath);

        $this->assertEquals('other', $result['type']);
        $this->assertEquals('ProbeUpload', $result['class']);
        $this->assertFileExists(base_path('extensions/Others/ProbeUpload/ProbeUpload.php'));
        $this->assertNotNull(ExtensionModel::query()->where('extension', 'probeupload')->first());

        $fqcn = 'Extensions\\Others\\ProbeUpload\\ProbeUpload';
        $this->assertTrue($fqcn::$installed);

        File::delete($zipPath);
    }

    public function test_make_extension_command_creates_skeleton(): void
    {
        $this->createdSlugs[] = 'ProbeCmd';

        $code = Artisan::call('extension:create', ['name' => 'ProbeCmd', 'type' => 'other']);

        $this->assertEquals(0, $code);
        $this->assertFileExists(base_path('extensions/Others/ProbeCmd/ProbeCmd.php'));
        $this->assertFileExists(base_path('extensions/Others/ProbeCmd/config.json'));
    }

    public function test_admin_extensions_page_renders(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.extensions.index'))
            ->assertOk()
            ->assertSee(__('Extensions'));
    }
}
