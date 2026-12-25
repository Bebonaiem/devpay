<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Checks GitHub Releases for newer versions of Devliopay and applies
 * in-place updates safely while preserving .env, storage, SQLite DBs,
 * and custom third-party extensions/themes.
 */
class UpdateService
{
    public const CACHE_KEY = 'devliopay:latest_release';

    /** @var array<int, string> */
    protected const ALLOWED_DOWNLOAD_HOSTS = [
        'api.github.com',
        'github.com',
        'codeload.github.com',
        'objects.githubusercontent.com',
    ];

    /** @var array<int, string> */
    protected const PROTECTED_PREFIXES = [
        '.env',
        '.git',
        'storage',
        'node_modules',
        'public/storage',
        'bootstrap/cache',
    ];

    public function currentVersion(): string
    {
        $stored = trim((string) (Setting::get('system.version') ?: ''));
        $base = trim((string) config('devliopay.version', '1.0.0'));

        if ($stored !== '' && version_compare($this->normalize($stored), $this->normalize($base), '>=')) {
            return $this->normalize($stored);
        }

        return $this->normalize($base);
    }

    public function repository(): string
    {
        $repo = trim((string) config('devliopay.github_repo', 'Bebonaiem/devpay'));

        if (preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $repo) !== 1) {
            return 'Bebonaiem/devpay';
        }

        return $repo;
    }

    /**
     * Query GitHub latest release (cached for 30 min unless $force = true).
     *
     * @return array<string, mixed>
     */
    public function check(bool $force = false): array
    {
        if (! $force) {
            $cached = Cache::get(self::CACHE_KEY);
            if (is_array($cached) && ($cached['current_version'] ?? null) === $this->currentVersion()) {
                return $cached;
            }
        }

        $repo = $this->repository();
        $current = $this->currentVersion();

        $result = [
            'ok' => false,
            'repo' => $repo,
            'current_version' => $current,
            'latest_version' => $current,
            'latest_tag' => 'v'.$current,
            'release_name' => null,
            'release_notes' => null,
            'release_url' => "https://github.com/{$repo}/releases",
            'zip_url' => null,
            'published_at' => null,
            'update_available' => false,
            'checked_at' => now()->toIso8601String(),
            'error' => null,
        ];

        try {
            $response = Http::withHeaders([
                'Accept' => 'application/vnd.github+json',
                'User-Agent' => 'Devliopay-Updater/'.$current,
            ])->timeout(10)->get("https://api.github.com/repos/{$repo}/releases/latest");

            if ($response->status() === 404) {
                $result['ok'] = true;
                $result['error'] = 'No published release found on GitHub yet.';
            } elseif ($response->failed()) {
                $result['error'] = 'GitHub API returned HTTP '.$response->status().'.';
            } else {
                $data = (array) $response->json();
                $tag = trim((string) ($data['tag_name'] ?? ''));
                $latest = $this->normalize($tag);

                if ($tag === '' || $latest === '') {
                    $result['error'] = 'Release response did not contain a valid tag.';
                } else {
                    $zipUrl = $this->pickZipUrl($data);

                    $result['ok'] = true;
                    $result['latest_tag'] = $tag;
                    $result['latest_version'] = $latest;
                    $result['release_name'] = (string) ($data['name'] ?? $tag);
                    $result['release_notes'] = (string) ($data['body'] ?? '');
                    $result['release_url'] = (string) ($data['html_url'] ?? $result['release_url']);
                    $result['published_at'] = $data['published_at'] ?? null;
                    $result['zip_url'] = $zipUrl;
                    $result['update_available'] = version_compare($latest, $current, '>');
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Update check failed', ['error' => $e->getMessage()]);
            $result['error'] = $e->getMessage();
        }

        if ($result['ok']) {
            Cache::put(self::CACHE_KEY, $result, now()->addMinutes(30));
        }

        return $result;
    }

    /** @return array<int, array{label: string, ok: bool, detail: string}> */
    public function preflight(): array
    {
        $composer = $this->composerBinary();
        $zipOk = class_exists(\ZipArchive::class);
        $writable = is_writable(base_path()) && is_writable(storage_path('app'));

        return [
            [
                'label' => 'PHP ZipArchive',
                'ok' => $zipOk,
                'detail' => $zipOk ? 'available' : 'missing php-zip extension',
            ],
            [
                'label' => 'Application directory writable',
                'ok' => $writable,
                'detail' => $writable ? base_path() : 'check folder ownership/permissions',
            ],
            [
                'label' => 'Composer binary',
                'ok' => $composer !== null,
                'detail' => $composer ?? 'not found in PATH (optional if release includes vendor/)',
            ],
            [
                'label' => 'GitHub repository',
                'ok' => true,
                'detail' => $this->repository(),
            ],
        ];
    }

    /**
     * Download and apply the latest GitHub release safely.
     *
     * @return array{ok: bool, from_version: string, to_version: string, log: array<int, string>, error: ?string}
     */
    public function apply(bool $createBackup = true, bool $runComposer = true): array
    {
        $from = $this->currentVersion();
        $steps = [];

        $lock = Cache::lock('devliopay:updater', 300);

        if (! $lock->get()) {
            return [
                'ok' => false,
                'from_version' => $from,
                'to_version' => $from,
                'log' => $steps,
                'error' => 'Another update is already running.',
            ];
        }

        $workDir = storage_path('app/updates/run-'.uniqid());
        $zipPath = $workDir.'/release.zip';
        $extractDir = $workDir.'/extracted';
        $wasDown = app()->isDownForMaintenance();
        $enteredMaintenance = false;

        try {
            if (! class_exists(\ZipArchive::class)) {
                throw new \RuntimeException('The PHP zip extension is required for automatic updates.');
            }

            $check = $this->check(true);

            if (! $check['ok']) {
                throw new \RuntimeException((string) ($check['error'] ?? 'Could not reach GitHub.'));
            }

            if (! $check['update_available']) {
                throw new \RuntimeException('Already running the latest version (v'.$from.').');
            }

            $zipUrl = (string) ($check['zip_url'] ?? '');
            $latestVersion = (string) $check['latest_version'];
            $latestTag = (string) $check['latest_tag'];

            if (! $this->isAllowedDownloadUrl($zipUrl)) {
                throw new \RuntimeException('Blocked untrusted release download URL.');
            }

            if ($createBackup) {
                $exit = Artisan::call('billing:backup');
                if ($exit !== 0) {
                    throw new \RuntimeException('Pre-update database backup failed. Update aborted safely.');
                }
                $steps[] = 'Database backup completed.';
            }

            File::ensureDirectoryExists($extractDir);

            $download = Http::withHeaders([
                'Accept' => 'application/vnd.github+json',
                'User-Agent' => 'Devliopay-Updater/'.$from,
            ])->timeout(120)->sink($zipPath)->get($zipUrl);

            if ($download->failed() || ! is_file($zipPath) || filesize($zipPath) === 0) {
                throw new \RuntimeException('Failed to download release archive from GitHub (HTTP '.$download->status().').');
            }

            $steps[] = "Downloaded {$latestTag} (".max(1, (int) round(filesize($zipPath) / 1024)).' KB).';

            $this->extractSafely($zipPath, $extractDir);
            $sourceRoot = $this->locateSourceRoot($extractDir);
            $steps[] = 'Archive verified and extracted safely.';

            $hasVendor = is_dir($sourceRoot.'/vendor');

            if (! $wasDown) {
                Artisan::call('down', ['--retry' => 15]);
                $enteredMaintenance = true;
                $steps[] = 'Maintenance mode enabled.';
            }

            $copied = $this->copyReleaseFiles($sourceRoot, base_path());
            $steps[] = "Copied {$copied} application file(s) (preserved .env, storage, database, and custom extensions/themes).";

            if ($runComposer && ! $hasVendor) {
                $composer = $this->composerBinary();
                if ($composer !== null) {
                    $process = new Process(
                        [$composer, 'install', '--no-dev', '--optimize-autoloader', '--no-interaction'],
                        base_path(),
                        ['COMPOSER_ALLOW_SUPERUSER' => '1'],
                        null,
                        180
                    );
                    $process->run();

                    if (! $process->isSuccessful()) {
                        Log::warning('Composer install during update failed', ['output' => $process->getErrorOutput()]);
                        $steps[] = 'Warning: composer install failed — run it manually on the server.';
                    } else {
                        $steps[] = 'Composer dependencies updated.';
                    }
                } else {
                    $steps[] = 'Skipped composer install (binary not found in PATH).';
                }
            }

            Artisan::call('migrate', ['--force' => true]);
            $steps[] = 'Database migrations executed.';

            Setting::set('system.version', $latestVersion);
            Setting::set('system.last_updated_at', now()->toIso8601String());
            Setting::set('system.last_updated_tag', $latestTag);
            Setting::flushCache();

            Artisan::call('optimize:clear');
            if (app()->environment('production')) {
                Artisan::call('config:cache');
                Artisan::call('route:cache');
                Artisan::call('view:cache');
            }
            $steps[] = 'Application caches refreshed.';

            Artisan::call('queue:restart');
            $steps[] = 'Queue worker restart signal sent.';

            Cache::forget(self::CACHE_KEY);

            return [
                'ok' => true,
                'from_version' => $from,
                'to_version' => $latestVersion,
                'log' => $steps,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            Log::error('Self-update failed', ['error' => $e->getMessage(), 'from' => $from]);

            return [
                'ok' => false,
                'from_version' => $from,
                'to_version' => $from,
                'log' => $steps,
                'error' => $e->getMessage(),
            ];
        } finally {
            if ($enteredMaintenance) {
                try {
                    Artisan::call('up');
                } catch (\Throwable $e) {
                    Log::error('Failed to exit maintenance mode after update', ['error' => $e->getMessage()]);
                }
            }

            File::deleteDirectory($workDir);
            $lock->release();
        }
    }

    /** @param array<string, mixed> $release */
    protected function pickZipUrl(array $release): ?string
    {
        foreach ((array) ($release['assets'] ?? []) as $asset) {
            $name = strtolower((string) ($asset['name'] ?? ''));
            $url = (string) ($asset['browser_download_url'] ?? '');

            if (str_ends_with($name, '.zip') && $this->isAllowedDownloadUrl($url)) {
                return $url;
            }
        }

        $zipball = (string) ($release['zipball_url'] ?? '');

        return $this->isAllowedDownloadUrl($zipball) ? $zipball : null;
    }

    protected function isAllowedDownloadUrl(string $url): bool
    {
        $parts = parse_url($url);

        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        return $scheme === 'https' && in_array($host, self::ALLOWED_DOWNLOAD_HOSTS, true);
    }

    protected function extractSafely(string $zipPath, string $extractDir): void
    {
        $zip = new \ZipArchive;

        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException('Failed to open the downloaded release zip.');
        }

        try {
            $maxEntries = 15000;
            $maxBytes = 250 * 1024 * 1024;
            $totalBytes = 0;

            if ($zip->numFiles > $maxEntries) {
                throw new \RuntimeException('Release archive contains too many entries.');
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);

                if (
                    str_starts_with($name, '/')
                    || str_contains($name, '\\')
                    || str_contains($name, '..')
                    || preg_match('/^[A-Za-z]:/', $name) === 1
                ) {
                    throw new \RuntimeException('Unsafe path in release archive: '.$name);
                }

                $stat = $zip->statIndex($i);
                if (is_array($stat)) {
                    $totalBytes += (int) ($stat['size'] ?? 0);
                    if ($totalBytes > $maxBytes) {
                        throw new \RuntimeException('Release archive exceeds maximum allowed size.');
                    }

                    $extAttrs = 0;
                    $opsys = 0;
                    if ($zip->getExternalAttributesIndex($i, $opsys, $extAttrs) && $opsys === \ZipArchive::OPSYS_UNIX) {
                        if ((($extAttrs >> 16) & 0170000) === 0120000) {
                            throw new \RuntimeException('Symlinks are not allowed in release archives.');
                        }
                    }
                }
            }

            if (! $zip->extractTo($extractDir)) {
                throw new \RuntimeException('Failed to extract the release archive.');
            }
        } finally {
            $zip->close();
        }
    }

    protected function locateSourceRoot(string $extractDir): string
    {
        if (is_file($extractDir.'/artisan') && is_file($extractDir.'/composer.json')) {
            return $extractDir;
        }

        foreach (glob($extractDir.'/*', GLOB_ONLYDIR) ?: [] as $sub) {
            if (is_file($sub.'/artisan') && is_file($sub.'/composer.json')) {
                return $sub;
            }
        }

        throw new \RuntimeException('Downloaded archive does not look like a valid Devliopay release.');
    }

    protected function copyReleaseFiles(string $sourceRoot, string $targetRoot): int
    {
        $sourceRoot = rtrim(str_replace('\\', '/', $sourceRoot), '/');
        $targetRoot = rtrim(str_replace('\\', '/', $targetRoot), '/');
        $count = 0;

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourceRoot, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $full = str_replace('\\', '/', $item->getPathname());
            $relative = ltrim(substr($full, strlen($sourceRoot)), '/');

            if ($relative === '' || $this->isProtectedPath($relative)) {
                continue;
            }

            $dest = $targetRoot.'/'.$relative;

            if ($item->isDir()) {
                File::ensureDirectoryExists($dest);
            } else {
                File::ensureDirectoryExists(dirname($dest));
                File::copy($full, $dest);
                $count++;
            }
        }

        return $count;
    }

    protected function isProtectedPath(string $relative): bool
    {
        $normalized = ltrim(str_replace('\\', '/', $relative), '/');

        if ($normalized === '.env.example') {
            return false;
        }

        if (str_starts_with($normalized, 'database/') && preg_match('/\.sqlite(-shm|-wal)?$/i', $normalized) === 1) {
            return true;
        }

        foreach (self::PROTECTED_PREFIXES as $prefix) {
            if ($normalized === $prefix || str_starts_with($normalized, $prefix.'/')) {
                return true;
            }
        }

        if (str_starts_with($normalized, '.env.')) {
            return true;
        }

        return false;
    }

    protected function composerBinary(): ?string
    {
        $finder = new ExecutableFinder;

        return $finder->find('composer') ?: (is_file('/usr/local/bin/composer') ? '/usr/local/bin/composer' : null);
    }

    protected function normalize(string $version): string
    {
        return ltrim(trim($version), "vV \t\n\r");
    }
}
