<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        $disk = Storage::disk('local');
        $files = collect($disk->files('backups'))
            ->filter(fn (string $path) => preg_match('/^(database|files)-[A-Za-z0-9_-]+\.(sqlite|sql|zip)$/', basename($path)) === 1)
            ->map(function (string $path) use ($disk) {
                $name = basename($path);

                return [
                    'name' => $name,
                    'type' => str_starts_with($name, 'files-') ? 'files' : 'database',
                    'ext' => strtolower(pathinfo($name, PATHINFO_EXTENSION)),
                    'size' => (int) $disk->size($path),
                    'modified_at' => (int) $disk->lastModified($path),
                ];
            })
            ->sortByDesc('modified_at')
            ->values();

        return view('admin.backups.index', [
            'backups' => $files,
            'driver' => (string) config('database.connections.'.config('database.default').'.driver'),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $includeFiles = $request->boolean('files');
        $params = $includeFiles ? ['--files' => true] : [];
        $exit = Artisan::call('billing:backup', $params);

        if ($exit !== 0) {
            return back()->withErrors(['backup' => __('Backup failed: :msg', ['msg' => trim(Artisan::output()) ?: 'unknown error'])]);
        }

        ActivityLog::record('backup.created', null, ['files' => $includeFiles]);

        return back()->with('status', __('Backup created successfully.'));
    }

    public function download(string $filename): StreamedResponse
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
        $path = $this->resolveSafePath($filename);

        return Storage::disk('local')->download($path, basename($path));
    }

    public function destroy(string $filename)
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
        $path = $this->resolveSafePath($filename);

        Storage::disk('local')->delete($path);
        ActivityLog::record('backup.deleted', null, ['filename' => basename($path)]);

        return back()->with('status', __('Backup deleted.'));
    }

    public function restore(string $filename)
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
        $path = $this->resolveSafePath($filename);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        abort_unless(in_array($ext, ['sqlite', 'sql'], true), 422, __('Only database backups (.sqlite or .sql) can be restored.'));

        // Always snapshot the current state first so restoration is reversible.
        $safetyExit = Artisan::call('billing:backup');
        if ($safetyExit !== 0) {
            return back()->withErrors(['backup' => __('Could not create safety backup before restore; aborted.')]);
        }

        $connection = (string) config('database.default');
        $driver = (string) config("database.connections.{$connection}.driver");
        $fullPath = Storage::disk('local')->path($path);

        try {
            if ($driver === 'sqlite' && $ext === 'sqlite') {
                $dbFile = (string) config("database.connections.{$connection}.database");
                abort_if($dbFile === ':memory:', 422, __('Cannot restore into an in-memory SQLite database.'));

                DB::disconnect($connection);
                if (! copy($fullPath, $dbFile)) {
                    throw new \RuntimeException('Failed to copy SQLite backup into place.');
                }
                DB::reconnect($connection);
            } elseif (in_array($driver, ['mysql', 'mariadb'], true) && $ext === 'sql') {
                $this->restoreMysql($connection, $fullPath);
            } else {
                return back()->withErrors(['backup' => __('Backup format (:ext) does not match active database driver (:driver).', ['ext' => $ext, 'driver' => $driver])]);
            }
        } catch (\Throwable $e) {
            return back()->withErrors(['backup' => __('Restore failed: :msg', ['msg' => $e->getMessage()])]);
        }

        Artisan::call('optimize:clear');
        ActivityLog::record('backup.restored', null, ['filename' => basename($path)]);

        return back()->with('status', __('Database restored from :file. A safety backup of the previous state was saved first.', ['file' => basename($path)]));
    }

    protected function resolveSafePath(string $filename): string
    {
        $clean = basename($filename);
        abort_unless(preg_match('/^(database|files)-[A-Za-z0-9_-]+\.(sqlite|sql|zip)$/', $clean) === 1, 404);

        $path = 'backups/'.$clean;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return $path;
    }

    protected function restoreMysql(string $connection, string $sqlPath): void
    {
        $cfg = config("database.connections.{$connection}");
        $host = (string) ($cfg['host'] ?? '127.0.0.1');
        $port = (string) ($cfg['port'] ?? 3306);
        $user = (string) ($cfg['username'] ?? '');
        $pass = (string) ($cfg['password'] ?? '');
        $db = (string) ($cfg['database'] ?? '');

        $cmd = sprintf(
            'mysql --host=%s --port=%s --user=%s %s',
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
            0 => ['file', $sqlPath, 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, null, $env);

        if (! is_resource($process)) {
            throw new \RuntimeException('Could not start mysql restore process.');
        }

        stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);

        if ($code !== 0) {
            throw new \RuntimeException(trim($stderr) ?: 'mysql exited with code '.$code);
        }
    }
}
