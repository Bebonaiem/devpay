<?php

namespace Tests\Feature;

use App\Events\ServiceCreated;
use App\Models\Extension as ExtensionModel;
use App\Models\Service;
use App\Models\User;
use App\Services\ExtensionManager;
use App\Services\Extensions\UploadExtensionService;
use App\Services\GatewayManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExtensionsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected array $createdSlugs = [];

    protected array $createdGateways = [];

    protected array $createdServers = [];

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

        foreach ($this->createdGateways as $class) {
            File::deleteDirectory(base_path('gateways/'.$class));
        }

        foreach ($this->createdServers as $class) {
            File::deleteDirectory(base_path('Servers/'.$class));
        }

        File::deleteDirectory(storage_path('app/extensions-staged'));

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

    public function test_upload_stages_extension_gateway_and_server_without_installing(): void
    {
        // 1. Extension upload -> staged only (not installed yet) -> install -> exists
        $extClass = 'ProbeStageExt';
        $this->createdSlugs[] = $extClass;
        $extZip = $this->makeZipFile($extClass, $this->probeCode($extClass), 'Extensions\\Others\\'.$extClass.'\\'.$extClass);

        $this->actingAs($this->admin)
            ->post(route('admin.extensions.upload'), ['extension' => new UploadedFile($extZip, 'ext.zip', 'application/zip', null, true)])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDirectoryDoesNotExist(base_path('extensions/Others/'.$extClass));
        $stagedExt = app(UploadExtensionService::class)->staged()->firstWhere('class', $extClass);
        $this->assertNotNull($stagedExt);
        $this->assertSame('other', $stagedExt['type']);

        $this->actingAs($this->admin)
            ->get(route('admin.extensions.index'))
            ->assertOk()
            ->assertSee($extClass)
            ->assertSee(__('Install'))
            ->assertSee(__('Delete'));

        $this->actingAs($this->admin)
            ->post(route('admin.extensions.staged.install', $stagedExt['id']))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertFileExists(base_path('extensions/Others/'.$extClass.'/'.$extClass.'.php'));
        $this->assertNull(app(UploadExtensionService::class)->staged()->firstWhere('class', $extClass));
        File::delete($extZip);

        // 2. Gateway upload -> auto-detected as gateway -> install -> discoverable -> delete custom -> protect built-in
        $gwClass = 'ProbeStagePay';
        $this->createdGateways[] = $gwClass;
        $gwCode = <<<PHP
<?php

namespace Gateways\\{$gwClass};

use App\\Contracts\\PaymentGateway;
use App\\Models\\Invoice;
use App\\Models\\User;
use Illuminate\\Http\\Request;

class {$gwClass} implements PaymentGateway
{
    public function slug(): string { return 'probestagepay'; }
    public function pay(Invoice \$invoice): string { return '/'; }
    public function handleWebhook(Request \$request): bool { return false; }
    public function verifyCheckoutSession(string \$sessionId, ?int \$expectedInvoiceId = null): array { return ['ok' => false, 'message' => 'nope']; }
    public function refund(Invoice \$invoice): array { return ['ok' => false, 'message' => 'nope']; }
    public function testConnection(): array { return ['ok' => true, 'message' => 'ok']; }
    public function supportsBillingAgreements(): bool { return false; }
    public function createBillingAgreement(User \$user): string { return '/'; }
    public function charge(Invoice \$invoice, User \$user): bool { return false; }
    public function setInstanceConfig(?array \$settings, ?int \$instanceId = null): void {}
    public function instanceId(): ?int { return null; }
}
PHP;
        $gwZip = $this->makeZipFile($gwClass, $gwCode, 'Gateways\\'.$gwClass.'\\'.$gwClass);

        $this->actingAs($this->admin)
            ->post(route('admin.extensions.upload'), ['extension' => new UploadedFile($gwZip, 'gw.zip', 'application/zip', null, true)])
            ->assertRedirect();

        $this->assertDirectoryDoesNotExist(base_path('gateways/'.$gwClass));
        $stagedGw = app(UploadExtensionService::class)->staged()->firstWhere('class', $gwClass);
        $this->assertNotNull($stagedGw);
        $this->assertSame('gateway', $stagedGw['type']);

        $this->actingAs($this->admin)
            ->post(route('admin.extensions.staged.install', $stagedGw['id']))
            ->assertRedirect();

        $this->assertNotNull(app(GatewayManager::class)->find('probestagepay'));

        $this->actingAs($this->admin)
            ->delete(route('admin.extensions.installed.destroy', ['type' => 'gateway', 'slug' => 'probestagepay']))
            ->assertRedirect();
        $this->assertDirectoryDoesNotExist(base_path('gateways/'.$gwClass));

        $this->actingAs($this->admin)
            ->delete(route('admin.extensions.installed.destroy', ['type' => 'gateway', 'slug' => 'stripe']))
            ->assertStatus(422);
        File::delete($gwZip);

        // 3. Server upload -> auto-detected as server -> delete from server before installing
        $srvClass = 'ProbeStageSrv';
        $this->createdServers[] = $srvClass;
        $srvCode = <<<PHP
<?php

namespace Servers\\{$srvClass};

use App\\Contracts\\GameServer;
use App\\Models\\Service;
use App\\Models\\User;

class {$srvClass} implements GameServer
{
    public function slug(): string { return 'probestagesrv'; }
    public function fetchOptions(): array { return []; }
    public function createServer(Service \$service, array \$settings, array \$properties): void {}
    public function suspendServer(Service \$service, array \$settings, array \$properties): void {}
    public function unsuspendServer(Service \$service, array \$settings, array \$properties): void {}
    public function terminateServer(Service \$service, array \$settings, array \$properties): void {}
    public function upgradeServer(Service \$service, array \$settings, array \$properties): void {}
    public function transferServer(Service \$service, User \$newOwner, array \$settings, array \$properties): void {}
    public function renameServer(Service \$service, string \$name, array \$settings, array \$properties): void {}
    public function loginUrl(Service \$service, array \$settings, array \$properties): ?string { return null; }
    public function nodeStatus(): array { return []; }
    public function testConnection(): array { return ['ok' => true, 'message' => 'ok']; }
    public function powerAction(Service \$service, string \$signal): bool { return false; }
    public function eggsForNest(int \$nestId): array { return []; }
    public function allocationsForNode(int \$nodeId): array { return []; }
    public function getProductConfig(array \$values = []): array { return []; }
    public function getServiceActions(Service \$service): array { return []; }
    public function setInstanceConfig(?array \$settings, ?int \$instanceId = null): void {}
    public function instanceId(): ?int { return null; }
}
PHP;
        $srvZip = $this->makeZipFile($srvClass, $srvCode, 'Servers\\'.$srvClass.'\\'.$srvClass);

        $this->actingAs($this->admin)
            ->post(route('admin.extensions.upload'), ['extension' => new UploadedFile($srvZip, 'srv.zip', 'application/zip', null, true)])
            ->assertRedirect();

        $stagedSrv = app(UploadExtensionService::class)->staged()->firstWhere('class', $srvClass);
        $this->assertNotNull($stagedSrv);
        $this->assertSame('server', $stagedSrv['type']);

        $this->actingAs($this->admin)
            ->delete(route('admin.extensions.staged.destroy', $stagedSrv['id']))
            ->assertRedirect();

        $this->assertNull(app(UploadExtensionService::class)->staged()->firstWhere('class', $srvClass));
        $this->assertDirectoryDoesNotExist(base_path('Servers/'.$srvClass));
        File::delete($srvZip);
    }

    protected function makeZipFile(string $class, string $code, string $fqcn): string
    {
        $zipPath = storage_path('app/'.strtolower($class).'.zip');
        File::ensureDirectoryExists(dirname($zipPath));

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        $zip->addFromString($class.'/'.$class.'.php', $code);
        $zip->addFromString($class.'/config.json', json_encode([
            'slug' => strtolower($class),
            'name' => $class,
            'version' => '1.0.0',
            'author' => 'Tests',
            'class' => $fqcn,
            'fields' => [],
        ]));
        $zip->close();

        return $zipPath;
    }
}
