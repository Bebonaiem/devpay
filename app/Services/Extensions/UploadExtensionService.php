<?php

namespace App\Services\Extensions;

use App\Classes\Extension\Extension;
use App\Contracts\GameServer;
use App\Contracts\PaymentGateway;
use App\Models\Extension as ExtensionModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Stage, install, update, or remove extensions, servers, and gateways
 * from uploaded zip archives. Packages must contain the class file at
 * the archive root (or one level down) plus a config.json.
 */
class UploadExtensionService
{
    /** @var array<int, string> */
    public const RESERVED_NAMES = ['pterodactyl', 'stripe', 'paypal', 'manual', 'gateway', 'server', 'extension'];

    protected function stagingRoot(): string
    {
        return storage_path('app/extensions-staged');
    }

    /**
     * Validate and stage an uploaded zip without installing it.
     * Auto-detects whether the package is a server, gateway, or extension.
     *
     * @return array<string, mixed>
     */
    public function stage(string $filePath, string $originalName = '', ?int $userId = null): array
    {
        if (! file_exists($filePath) || ! is_readable($filePath)) {
            throw new \RuntimeException('File does not exist or is not readable.');
        }

        if (strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) !== 'zip') {
            throw new \RuntimeException('Invalid file type. Only zip files are allowed.');
        }

        $extractPath = storage_path('app/extensions/'.uniqid());

        if (! is_dir($extractPath) && ! mkdir($extractPath, 0755, true)) {
            throw new \RuntimeException('Failed to create extraction directory.');
        }

        try {
            $this->unzip($filePath, $extractPath);
            $path = $this->validateExtensionPath($extractPath);
            [$type, $class] = $this->getExtensionType($path);

            $config = $this->readConfig($path);
            $slug = strtolower((string) ($config['slug'] ?? $class));

            if (! preg_match('/^[a-z0-9_-]+$/i', $slug)) {
                throw new \RuntimeException('Invalid package slug in config.json.');
            }

            $id = strtolower(Str::random(16));
            $stageDir = $this->stagingRoot().'/'.$id;
            $packageDir = $stageDir.'/package';

            File::ensureDirectoryExists($packageDir);

            if (! File::copyDirectory($path, $packageDir)) {
                File::deleteDirectory($stageDir);
                throw new \RuntimeException('Failed to stage the uploaded package.');
            }

            $meta = [
                'id' => $id,
                'type' => $type,
                'class' => $class,
                'slug' => $slug,
                'name' => (string) ($config['name'] ?? $class),
                'version' => (string) ($config['version'] ?? '1.0.0'),
                'author' => (string) ($config['author'] ?? ''),
                'filename' => $originalName !== '' ? basename($originalName) : basename($filePath),
                'size' => (int) filesize($filePath),
                'uploaded_at' => now()->toIso8601String(),
                'uploaded_by' => $userId,
            ];

            File::put($stageDir.'/meta.json', json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } catch (\Throwable $e) {
            File::deleteDirectory($extractPath);

            throw $e;
        }

        File::deleteDirectory($extractPath);

        return $this->enrichStagedMeta($meta);
    }

    /**
     * List all staged packages awaiting installation, newest first.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function staged(): Collection
    {
        $root = $this->stagingRoot();

        if (! is_dir($root)) {
            return collect();
        }

        $items = collect();

        foreach (glob($root.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $id = basename($dir);

            if (! $this->isValidStageId($id)) {
                continue;
            }

            $metaFile = $dir.'/meta.json';
            $packageDir = $dir.'/package';

            if (! is_file($metaFile) || ! is_dir($packageDir)) {
                continue;
            }

            $meta = json_decode((string) file_get_contents($metaFile), true);

            if (! is_array($meta) || empty($meta['type']) || empty($meta['class'])) {
                continue;
            }

            $meta['id'] = $id;
            $items->push($this->enrichStagedMeta($meta));
        }

        return $items->sortByDesc('uploaded_at')->values();
    }

    /**
     * Install a previously staged package by ID and remove it from staging.
     *
     * @return array{type: string, class: string, slug: string, name: string, updating: bool}
     */
    public function installStaged(string $id): array
    {
        [$stageDir, $meta] = $this->resolveStaged($id);
        $packageDir = $stageDir.'/package';

        if (! is_dir($packageDir)) {
            throw new \RuntimeException('Staged package files are missing.');
        }

        $type = (string) $meta['type'];
        $class = (string) $meta['class'];
        $slug = (string) ($meta['slug'] ?? strtolower($class));
        $name = (string) ($meta['name'] ?? $class);

        if (! in_array($type, ['server', 'gateway', 'other'], true) || ! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $class)) {
            throw new \RuntimeException('Invalid staged package metadata.');
        }

        if (in_array(strtolower($class), self::RESERVED_NAMES, true)) {
            throw new \RuntimeException('Extension class name is reserved: '.$class);
        }

        $destinationPath = $this->destinationFor($type, $class);
        $updating = is_dir($destinationPath);
        $oldVersion = $updating ? $this->versionFromConfig($destinationPath) : null;

        if ($updating) {
            File::deleteDirectory($destinationPath);
        }

        if (! File::copyDirectory($packageDir, $destinationPath)) {
            throw new \RuntimeException('Failed to move the package files to the destination.');
        }

        File::deleteDirectory($stageDir);

        $this->callLifecycleHook($type, $class, $slug, $updating, $oldVersion);

        return [
            'type' => $type,
            'class' => $class,
            'slug' => $slug,
            'name' => $name,
            'updating' => $updating,
        ];
    }

    /**
     * Delete a staged package from the server without installing it.
     *
     * @return array<string, mixed>
     */
    public function deleteStaged(string $id): array
    {
        [$stageDir, $meta] = $this->resolveStaged($id);
        File::deleteDirectory($stageDir);

        return $this->enrichStagedMeta($meta);
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    protected function resolveStaged(string $id): array
    {
        if (! $this->isValidStageId($id)) {
            throw new \RuntimeException('Invalid staged package ID.');
        }

        $stageDir = $this->stagingRoot().'/'.$id;
        $metaFile = $stageDir.'/meta.json';

        if (! is_dir($stageDir) || ! is_file($metaFile)) {
            throw new \RuntimeException('Staged package not found.');
        }

        $meta = json_decode((string) file_get_contents($metaFile), true);

        if (! is_array($meta) || empty($meta['type']) || empty($meta['class'])) {
            throw new \RuntimeException('Staged package metadata is invalid.');
        }

        $meta['id'] = $id;

        return [$stageDir, $meta];
    }

    protected function isValidStageId(string $id): bool
    {
        return preg_match('/^[a-z0-9]{8,32}$/i', $id) === 1;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    protected function enrichStagedMeta(array $meta): array
    {
        $type = (string) ($meta['type'] ?? 'other');
        $class = (string) ($meta['class'] ?? '');
        $destination = $this->destinationFor($type, $class);
        $updating = $class !== '' && is_dir($destination);

        $meta['updating'] = $updating;
        $meta['installed_version'] = $updating ? $this->versionFromConfig($destination) : null;
        $meta['target_path'] = match ($type) {
            'server' => 'Servers/'.$class,
            'gateway' => 'gateways/'.$class,
            default => 'extensions/Others/'.$class,
        };

        return $meta;
    }

    /**
     * @return array{type: string, class: string, slug: string, updating: bool}
     */
    public function handle(string $filePath): array
    {
        if (! file_exists($filePath) || ! is_readable($filePath)) {
            throw new \RuntimeException('File does not exist or is not readable.');
        }

        if (strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) !== 'zip') {
            throw new \RuntimeException('Invalid file type. Only zip files are allowed.');
        }

        $extractPath = storage_path('app/extensions/'.uniqid());

        if (! is_dir($extractPath) && ! mkdir($extractPath, 0755, true)) {
            throw new \RuntimeException('Failed to create extraction directory.');
        }

        try {
            $this->unzip($filePath, $extractPath);
            $path = $this->validateExtensionPath($extractPath);
            [$type, $class] = $this->getExtensionType($path);

            $slug = $this->slugFromConfig($path, $class);
            $destinationPath = $this->destinationFor($type, $class);
            $updating = is_dir($destinationPath);
            $oldVersion = $updating ? $this->versionFromConfig($destinationPath) : null;

            if ($updating) {
                File::deleteDirectory($destinationPath);
            }

            if (! File::copyDirectory($path, $destinationPath)) {
                throw new \RuntimeException('Failed to move the extension files to the destination.');
            }
        } catch (\Throwable $e) {
            File::deleteDirectory($extractPath);

            throw $e;
        }

        File::deleteDirectory($extractPath);

        $this->callLifecycleHook($type, $class, $slug, $updating, $oldVersion);

        return ['type' => $type, 'class' => $class, 'slug' => $slug, 'updating' => $updating];
    }

    protected function destinationFor(string $type, string $class): string
    {
        return match ($type) {
            'server' => base_path('Servers/'.$class),
            'gateway' => base_path('gateways/'.$class),
            default => base_path('extensions/Others/'.$class),
        };
    }

    protected function callLifecycleHook(string $type, string $class, string $slug, bool $updating, ?string $oldVersion): void
    {
        try {
            $fqcn = match ($type) {
                'server' => 'Servers\\'.$class.'\\'.$class,
                'gateway' => 'Gateways\\'.$class.'\\'.$class,
                default => 'Extensions\\Others\\'.$class.'\\'.$class,
            };

            $file = match ($type) {
                'server' => base_path('Servers/'.$class.'/'.$class.'.php'),
                'gateway' => base_path('gateways/'.$class.'/'.$class.'.php'),
                default => base_path('extensions/Others/'.$class.'/'.$class.'.php'),
            };

            if (! class_exists($fqcn, false) && is_file($file)) {
                require_once $file;
            }

            if (! class_exists($fqcn, false)) {
                return;
            }

            if ($type === 'other') {
                // Restore a soft-deleted row instead of inserting a
                // duplicate (unique type+extension would fail silently
                // inside the hook's try/catch).
                $row = ExtensionModel::query()->withTrashed()
                    ->where('type', 'other')->where('extension', $slug)->first();

                if ($row) {
                    $row->restore();
                    $row->update([
                        'name' => $this->nameFromConfig($file ? dirname($file) : '', $class),
                        'enabled' => true,
                    ]);
                } else {
                    $row = ExtensionModel::query()->create([
                        'type' => 'other',
                        'extension' => $slug,
                        'name' => $this->nameFromConfig($file ? dirname($file) : '', $class),
                        'enabled' => true,
                    ]);
                }

                $instance = new $fqcn($row->settings ?? [], $slug);
            } else {
                $instance = app($fqcn);
            }

            if ($instance instanceof Extension || method_exists($instance, 'installed')) {
                if ($updating) {
                    $instance->upgraded($oldVersion);
                } else {
                    $instance->installed();
                }
            }
        } catch (\Throwable) {
            // Hooks are best-effort: the files are already installed.
        }
    }

    protected function slugFromConfig(string $path, string $class): string
    {
        $config = $this->readConfig($path);

        return strtolower((string) ($config['slug'] ?? $class));
    }

    protected function nameFromConfig(string $path, string $class): string
    {
        $config = $this->readConfig($path);

        return (string) ($config['name'] ?? $class);
    }

    protected function versionFromConfig(string $path): ?string
    {
        $config = $this->readConfig($path);

        return $config['version'] ?? null;
    }

    /** @return array<string, mixed> */
    protected function readConfig(string $path): array
    {
        $file = $path.'/config.json';

        if (! is_file($file)) {
            return [];
        }

        $json = json_decode((string) file_get_contents($file), true);

        return is_array($json) ? $json : [];
    }

    /** @return array{0: string, 1: string} [type, class] */
    protected function getExtensionType(string $path): array
    {
        foreach (glob($path.'/*.php') ?: [] as $file) {
            $content = (string) file_get_contents($file);

            if (! preg_match('/namespace\s+([^;]+);/', $content, $ns) || ! preg_match('/^\s*class\s+([A-Za-z_][A-Za-z0-9_]*)\s*(?:extends|implements|\{)/m', $content, $cm)) {
                continue;
            }

            $fqcn = trim($ns[1]).'\\'.$cm[1];

            try {
                if (! class_exists($fqcn, false)) {
                    require_once $file;
                }
            } catch (\Throwable) {
                continue;
            }

            if (! class_exists($fqcn, false)) {
                continue;
            }

            if (is_subclass_of($fqcn, GameServer::class) || is_subclass_of($fqcn, PaymentGateway::class) || is_subclass_of($fqcn, Extension::class)) {
                $className = $cm[1];
                if (in_array(strtolower($className), self::RESERVED_NAMES, true)) {
                    throw new \RuntimeException('Extension class name is reserved: '.$className);
                }
            }

            if (is_subclass_of($fqcn, GameServer::class)) {
                return ['server', $cm[1]];
            }

            if (is_subclass_of($fqcn, PaymentGateway::class)) {
                return ['gateway', $cm[1]];
            }

            if (is_subclass_of($fqcn, Extension::class)) {
                return ['other', $cm[1]];
            }
        }

        throw new \RuntimeException('No valid extension class found in the provided path.');
    }

    protected function validateExtensionPath(string $path, int $depth = 0): string
    {
        if ($depth > 1) {
            throw new \RuntimeException('Maximum depth reached while validating extension path.');
        }

        if (glob($path.'/*.php')) {
            return $path;
        }

        foreach (glob($path.'/*', GLOB_ONLYDIR) ?: [] as $subDir) {
            if (basename($subDir) === '__MACOSX') {
                continue;
            }

            if (glob($subDir.'/*.php')) {
                return $this->validateExtensionPath($subDir, $depth + 1);
            }
        }

        throw new \RuntimeException('No valid extension files found in the provided path.');
    }

    protected function unzip(string $filePath, string $extractPath): void
    {
        $zip = new \ZipArchive;

        if ($zip->open($filePath) !== true) {
            throw new \RuntimeException('Failed to open the zip file.');
        }

        try {
            $maxEntries = 500;
            $maxTotalBytes = 50 * 1024 * 1024;
            $totalBytes = 0;

            if ($zip->numFiles > $maxEntries) {
                throw new \RuntimeException('Zip archive contains too many entries (max '.$maxEntries.').');
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);

                if (
                    str_starts_with($name, '/')
                    || str_contains($name, '\\')
                    || str_contains($name, '..')
                    || preg_match('/^[A-Za-z]:/', $name) === 1
                ) {
                    throw new \RuntimeException('Unsafe path in zip entry: '.$name);
                }

                $stat = $zip->statIndex($i);
                if (is_array($stat)) {
                    $totalBytes += (int) ($stat['size'] ?? 0);
                    if ($totalBytes > $maxTotalBytes) {
                        throw new \RuntimeException('Zip archive exceeds maximum uncompressed size (50 MB).');
                    }

                    $extAttrs = 0;
                    $opsys = 0;
                    if ($zip->getExternalAttributesIndex($i, $opsys, $extAttrs) && $opsys === \ZipArchive::OPSYS_UNIX) {
                        $mode = ($extAttrs >> 16) & 0170000;
                        if ($mode === 0120000) {
                            throw new \RuntimeException('Symlinks are not allowed in extension archives: '.$name);
                        }
                    }
                }
            }

            if (! $zip->extractTo($extractPath)) {
                throw new \RuntimeException('Failed to extract the zip file.');
            }
        } finally {
            $zip->close();
        }
    }
}
