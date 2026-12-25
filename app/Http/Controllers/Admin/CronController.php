<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CronRun;
use App\Models\Setting;
use Cron\CronExpression;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class CronController extends Controller
{
    /** @var array<string, string> */
    public const ALLOWED_COMMANDS = [
        'billing:suspend-expired' => 'Suspend active services past expiry with no paid renewal.',
        'billing:renew' => 'Mark overdue invoices, generate renewals, and auto-charge saved cards.',
        'billing:terminate-expired' => 'Terminate suspended services past the grace period.',
        'billing:sync-panel' => 'Synchronize service status and specs from connected panels.',
        'billing:abandoned-carts' => 'Send abandoned-cart reminder emails.',
        'billing:retry-provisioning' => 'Retry failed server provisioning and fulfillment.',
        'billing:backup --files' => 'Back up the database and uploaded files.',
        'billing:prune-logs' => 'Prune old activity and email log rows.',
    ];

    public function index(Schedule $schedule)
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        $expressions = [];

        foreach ($schedule->events() as $event) {
            foreach (array_keys(self::ALLOWED_COMMANDS) as $cmd) {
                if (str_contains((string) $event->command, $cmd)) {
                    $expressions[$cmd] = $event->expression;
                }
            }
        }

        $statsByCmd = CronRun::query()
            ->selectRaw('command, COUNT(*) as total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as ok_count, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as fail_count, MAX(ran_at) as last_ran_at', ['ok', 'failed'])
            ->groupBy('command')
            ->get()
            ->keyBy('command');

        $tasks = [];

        foreach (self::ALLOWED_COMMANDS as $command => $description) {
            $expr = $expressions[$command] ?? '—';
            $nextRun = null;

            if ($expr !== '—' && CronExpression::isValidExpression($expr)) {
                $nextRun = Carbon::instance((new CronExpression($expr))->getNextRunDate());
            }

            $agg = $statsByCmd->get($command);
            $latest = CronRun::query()->where('command', $command)->latest('ran_at')->first();

            $tasks[] = [
                'command' => $command,
                'description' => $description,
                'expression' => $expr,
                'next_run' => $nextRun,
                'last_run' => $latest?->ran_at,
                'last_status' => $latest?->status,
                'last_duration_ms' => $latest?->duration_ms,
                'last_output' => $latest?->output,
                'total' => (int) ($agg->total ?? 0),
                'ok_count' => (int) ($agg->ok_count ?? 0),
                'fail_count' => (int) ($agg->fail_count ?? 0),
            ];
        }

        $heartbeatRaw = Setting::get('cron.last_heartbeat_at');
        $heartbeat = null;

        if ($heartbeatRaw) {
            try {
                $heartbeat = Carbon::parse($heartbeatRaw);
            } catch (\Throwable) {
                $heartbeat = null;
            }
        }

        $summary = [
            'tasks' => count($tasks),
            'heartbeat' => $heartbeat,
            'healthy' => $heartbeat !== null && $heartbeat->gt(now()->subMinutes(15)),
            'runs_24h' => CronRun::query()->where('ran_at', '>=', now()->subDay())->count(),
            'fails_24h' => CronRun::query()->where('status', 'failed')->where('ran_at', '>=', now()->subDay())->count(),
        ];

        $history = CronRun::query()->latest('ran_at')->limit(30)->get();

        return view('admin.cron.index', compact('tasks', 'summary', 'history'));
    }

    public function run(Request $request)
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $command = (string) $request->input('command', '');

        if (! array_key_exists($command, self::ALLOWED_COMMANDS)) {
            return back()->withErrors(['cron' => __('Unknown scheduled command.')]);
        }

        $run = CronRun::runNow($command);

        ActivityLog::record('cron.ran_manually', null, [
            'command' => $command,
            'status' => $run->status,
            'duration_ms' => $run->duration_ms,
        ]);

        if ($run->status !== 'ok') {
            return back()->withErrors(['cron' => __('Command :cmd failed (:ms ms).', ['cmd' => $command, 'ms' => $run->duration_ms])]);
        }

        return back()->with('status', __('Command :cmd completed in :ms ms.', ['cmd' => $command, 'ms' => $run->duration_ms]));
    }
}
