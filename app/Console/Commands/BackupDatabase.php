<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class BackupDatabase extends Command
{
    protected $signature = 'billing:backup {--keep=7 : Number of backups to retain} {--files : Also zip uploaded files (public disk + private proofs/attachments)}';

    protected $description = 'Back up the database (optionally with uploaded files) to storage/app/private/backups and prune old backups';

    public function handle(): int
    {
        $connection = config('database.default');
        $driver = config("database.connections.{$connection}.driver");
        $keep = max(1, (int) $this->option('keep'));
        $stamp = Carbon::now()->format('Ymd-His');
        $disk = Storage::disk('local');

        try {
            if ($driver === 'sqlite') {
                $file = config("database.connections.{$connection}.database");

                if ($file === ':memory:' || ! is_file($file)) {
                    $this->error('SQLite database file not found (in-memory databases cannot be backed up).');

                    return self::FAILURE;
                }

                $path = "backups/database-{$stamp}.sqlite";
                $disk->put($path, file_get_contents($file));
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                $path = "backups/database-{$stamp}.sql";
                $dump = $this->dumpMysql($connection);

                if ($dump === null) {
                    return self::FAILURE;
                }

                $disk->put($path, $dump);
            } else {
                $this->error("Backups are not supported for database driver [{$driver}].");

                return self::FAILURE;
            }

            $this->info("Backup written to {$path}.");

            if ($this->option('files') && ! $this->backupFiles($disk, $stamp)) {
                $this->prune($disk, $keep);

                return self::FAILURE;
            }

            $this->prune($disk, $keep);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Zip the uploaded files that live outside the database: product
     * images (public disk) plus the private invoice proofs and ticket
     * attachments. The backups directory itself is never included
     * because the zip is built on a temp file outside storage.
     */
    private function backupFiles($disk, string $stamp): bool
    {
        if (! class_exists(ZipArchive::class)) {
            $this->error('The zip extension is required for --files backups.');

            return false;
        }

        $roots = [
            [Storage::disk('public')->path(''), 'public'],
            [Storage::disk('local')->path('invoice-proofs'), 'private/invoice-proofs'],
            [Storage::disk('local')->path('ticket-attachments'), 'private/ticket-attachments'],
        ];

        $zip = new ZipArchive;
        $tmp = tempnam(sys_get_temp_dir(), 'devliopay-files-');
        $count = 0;

        try {
            if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
                $this->error('Could not create the files backup archive.');

                return false;
            }

            foreach ($roots as [$root, $prefix]) {
                if (! is_dir($root)) {
                    continue;
                }

                $root = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::LEAVES_ONLY
                );

                foreach ($iterator as $file) {
                    if (! $file->isFile()) {
                        continue;
                    }

                    $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root)));
                    $zip->addFile($file->getPathname(), $prefix.'/'.$relative);
                    $count++;
                }
            }

            $zip->close();

            if ($count === 0) {
                $this->info('No uploaded files to back up.');

                return true;
            }

            $path = "backups/files-{$stamp}.zip";
            $disk->put($path, file_get_contents($tmp));
            $this->info("Files backup written to {$path} ({$count} files).");

            return true;
        } finally {
            @unlink($tmp);
        }
    }

    private function dumpMysql(string $connection): ?string
    {
        $cfg = config("database.connections.{$connection}");
        $host = (string) ($cfg['host'] ?? '127.0.0.1');
        $port = (string) ($cfg['port'] ?? 3306);
        $user = (string) ($cfg['username'] ?? '');
        $pass = (string) ($cfg['password'] ?? '');
        $db = (string) ($cfg['database'] ?? '');

        $cmd = sprintf(
            'mysqldump --host=%s --port=%s --user=%s %s',
            escapeshellarg($host),
            escapeshellarg($port),
            escapeshellarg($user),
            escapeshellarg($db)
        );

        $env = $_ENV;
        if ($pass !== '') {
            $env['MYSQL_PWD'] = $pass;
        }

        $pipes = [];
        $process = proc_open($cmd, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, null, $env);

        if (! is_resource($process)) {
            $this->error('Could not start mysqldump process.');

            return null;
        }

        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);

        if ($code !== 0) {
            $lines = array_filter(explode("\n", trim($stderr)));
            $this->error('mysqldump failed: '.implode("\n", array_slice($lines, -3)));

            return null;
        }

        return $stdout;
    }

    private function prune($disk, int $keep): void
    {
        $all = $disk->files('backups');

        foreach (['database-', 'files-'] as $prefix) {
            $files = collect($all)
                ->filter(fn ($f) => str_starts_with(basename($f), $prefix))
                ->sort()
                ->values();

            $excess = $files->count() - $keep;

            if ($excess > 0) {
                foreach ($files->take($excess) as $old) {
                    $disk->delete($old);
                }
            }
        }
    }
}
