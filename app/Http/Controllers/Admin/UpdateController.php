<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\UpdateService;
use Illuminate\Http\Request;

class UpdateController extends Controller
{
    public function index(UpdateService $updater)
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        $status = $updater->check(false);
        $preflight = $updater->preflight();
        $history = ActivityLog::query()
            ->with('actor')
            ->where('action', 'system.updated')
            ->latest()
            ->limit(10)
            ->get();

        return view('admin.updates.index', [
            'status' => $status,
            'preflight' => $preflight,
            'history' => $history,
        ]);
    }

    public function check(UpdateService $updater)
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        $status = $updater->check(true);

        if (! $status['ok']) {
            return back()->withErrors(['updates' => $status['error'] ?? __('Could not check GitHub for updates.')]);
        }

        if ($status['update_available']) {
            return back()->with('status', __('Update available: v:version', ['version' => $status['latest_version']]));
        }

        return back()->with('status', __('You are running the latest version (v:version).', ['version' => $status['current_version']]));
    }

    public function apply(Request $request, UpdateService $updater)
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $result = $updater->apply(
            createBackup: $request->boolean('backup', true),
            runComposer: $request->boolean('composer', true),
        );

        ActivityLog::record('system.updated', null, [
            'ok' => $result['ok'],
            'from' => $result['from_version'],
            'to' => $result['to_version'],
            'error' => $result['error'],
        ]);

        if (! $result['ok']) {
            return back()
                ->with('update_log', $result['log'])
                ->withErrors(['updates' => $result['error'] ?? __('Update failed.')]);
        }

        return back()
            ->with('update_log', $result['log'])
            ->with('status', __('Updated successfully from v:from to v:to.', [
                'from' => $result['from_version'],
                'to' => $result['to_version'],
            ]));
    }
}
