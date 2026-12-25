<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class MakeExtension extends Command
{
    protected $signature = 'extension:create {name} {type=other}';

    protected $description = 'Create a new extension skeleton (server, gateway or other)';

    public function handle(): int
    {
        $name = (string) $this->argument('name');
        $type = strtolower((string) $this->argument('type'));

        if (! preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $name)) {
            $this->error('Extension name must be alphanumeric and start with a letter.');

            return self::FAILURE;
        }

        if (! in_array($type, ['server', 'gateway', 'other'], true)) {
            $this->error('Type must be one of: server, gateway, other.');

            return self::FAILURE;
        }

        $class = Str::studly($name);
        $slug = Str::slug($name);
        $dir = match ($type) {
            'server' => base_path('Servers/'.$class),
            'gateway' => base_path('gateways/'.$class),
            default => base_path('extensions/Others/'.$class),
        };

        if (is_dir($dir)) {
            $this->error('Extension folder already exists: '.$dir);

            return self::FAILURE;
        }

        File::ensureDirectoryExists($dir);
        File::put($dir.'/'.$class.'.php', $this->classStub($type, $class));
        File::put($dir.'/config.json', json_encode([
            'slug' => $slug,
            'name' => $class,
            'version' => '1.0.0',
            'author' => 'Devliopay',
            'class' => match ($type) {
                'server' => 'Servers\\'.$class.'\\'.$class,
                'gateway' => 'Gateways\\'.$class.'\\'.$class,
                default => 'Extensions\\Others\\'.$class.'\\'.$class,
            },
            'fields' => [],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);

        $this->info('Extension created: '.$dir);

        return self::SUCCESS;
    }

    protected function classStub(string $type, string $class): string
    {
        return match ($type) {
            'server' => <<<PHP
<?php

namespace Servers\\{$class};

use App\\Contracts\\GameServer;
use App\\Models\\Service;
use App\\Models\\User;

class {$class} implements GameServer
{
    public function slug(): string
    {
        return '{$class}';
    }

    public function fetchOptions(): array
    {
        return [];
    }

    public function createServer(Service \$service, array \$settings, array \$properties): void
    {
        // Provision the server on your panel here.
    }

    public function suspendServer(Service \$service, array \$settings, array \$properties): void {}

    public function unsuspendServer(Service \$service, array \$settings, array \$properties): void {}

    public function terminateServer(Service \$service, array \$settings, array \$properties): void {}

    public function upgradeServer(Service \$service, array \$settings, array \$properties): void {}

    public function transferServer(Service \$service, User \$newOwner, array \$settings, array \$properties): void {}

    public function renameServer(Service \$service, string \$name, array \$settings, array \$properties): void {}

    public function loginUrl(Service \$service, array \$settings, array \$properties): ?string
    {
        return null;
    }

    public function nodeStatus(): array
    {
        return [];
    }

    public function testConnection(): array
    {
        return ['ok' => true, 'message' => 'Not implemented.'];
    }

    public function powerAction(Service \$service, string \$signal): bool
    {
        return false;
    }

    public function eggsForNest(int \$nestId): array
    {
        return [];
    }

    public function allocationsForNode(int \$nodeId): array
    {
        return [];
    }

    public function getProductConfig(array \$values = []): array
    {
        return [];
    }

    public function getServiceActions(Service \$service): array
    {
        return [];
    }

    public function setInstanceConfig(?array \$settings, ?int \$instanceId = null): void {}

    public function instanceId(): ?int
    {
        return null;
    }
}
PHP,
            'gateway' => <<<PHP
<?php

namespace Gateways\\{$class};

use App\\Contracts\\PaymentGateway;
use App\\Models\\Invoice;
use App\\Models\\User;
use Illuminate\\Http\\Request;

class {$class} implements PaymentGateway
{
    public function slug(): string
    {
        return '{$class}';
    }

    public function pay(Invoice \$invoice): string
    {
        // Start the payment and return a redirect URL.
        return route('home');
    }

    public function handleWebhook(Request \$request): bool
    {
        return false;
    }

    public function verifyCheckoutSession(string \$sessionId, ?int \$expectedInvoiceId = null): array
    {
        return ['ok' => false, 'message' => 'Not implemented.'];
    }

    public function refund(Invoice \$invoice): array
    {
        return ['ok' => false, 'message' => 'Not implemented.'];
    }

    public function testConnection(): array
    {
        return ['ok' => true, 'message' => 'Not implemented.'];
    }

    public function supportsBillingAgreements(): bool
    {
        return false;
    }

    public function createBillingAgreement(User \$user): string
    {
        abort(422, 'Saved cards are not supported.');
    }

    public function charge(Invoice \$invoice, User \$user): bool
    {
        return false;
    }

    public function setInstanceConfig(?array \$settings, ?int \$instanceId = null): void {}

    public function instanceId(): ?int
    {
        return null;
    }
}
PHP,
            default => <<<PHP
<?php

namespace Extensions\\Others\\{$class};

use App\\Classes\\Extension\\Extension;
use App\\Events\\ServiceCreated;
use Illuminate\\Support\\Facades\\Event;

class {$class} extends Extension
{
    public function boot(): void
    {
        Event::listen(ServiceCreated::class, function (ServiceCreated \$event) {
            // React to new services here (notify, sync, log...).
        });
    }
}
PHP,
        };
    }
}
