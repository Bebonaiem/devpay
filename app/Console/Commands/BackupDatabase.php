<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class BackupDatabase extends Command
{
    protected $signature = 'billing:backup {--keep=7 : Number of backups to retain}';

    protected $description = 'Back up the database to storage/app/backups and prune old backups';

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
            $this->prune($disk, $keep);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    private function dumpMysql(string $connection): ?string
    {
        $cfg = config("database.connections.{$connection}");
        $host = $cfg['host'] ?? '127.0.0.1';
        $port = $cfg['port'] ?? 3306;
        $user = $cfg['username'] ?? '';
        $pass = $cfg['password'] ?? '';
        $db = $cfg['database'] ?? '';

        $cmd = sprintf(
            'mysqldump --host=%s --port=%s --user=%s %s %s 2>&1',
            escapeshellarg($host),
            escapeshellarg($port),
            escapeshellarg($user),
            $pass !== '' ? '--password='.escapeshellarg($pass) : '',
            escapeshellarg($db)
        );

        $output = [];
        $code = 0;
        exec($cmd, $output, $code);

        if ($code !== 0) {
            $this->error('mysqldump failed: '.implode("\n", array_slice($output, -3)));

            return null;
        }

        return implode("\n", $output)."\n";
    }

    private function prune($disk, int $keep): void
    {
        $files = collect($disk->files('backups'))
            ->filter(fn ($f) => str_starts_with(basename($f), 'database-'))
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
