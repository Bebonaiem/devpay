<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $action = trim((string) $request->query('action', ''));
        $actorId = $request->integer('actor_id') ?: null;
        $from = trim((string) $request->query('from', ''));
        $to = trim((string) $request->query('to', ''));

        $logs = ActivityLog::query()
            ->with('actor')
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('action', 'like', "%{$q}%")
                        ->orWhere('ip', 'like', "%{$q}%")
                        ->orWhere('subject_type', 'like', "%{$q}%")
                        ->orWhere('meta', 'like', "%{$q}%")
                        ->orWhereHas('actor', fn ($u) => $u->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"));
                });
            })
            ->when($action !== '', fn ($query) => $query->where('action', $action))
            ->when($actorId !== null, fn ($query) => $query->where('actor_id', $actorId))
            ->when($from !== '', fn ($query) => $query->whereDate('created_at', '>=', $from))
            ->when($to !== '', fn ($query) => $query->whereDate('created_at', '<=', $to))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        $actions = ActivityLog::query()->distinct()->orderBy('action')->pluck('action');
        $actors = User::query()
            ->whereIn('id', ActivityLog::query()->whereNotNull('actor_id')->distinct()->pluck('actor_id'))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        $emailLogs = EmailLog::query()->with('user')->latest()->paginate(20, ['*'], 'emails')->withQueryString();

        return view('admin.logs.index', compact('logs', 'emailLogs', 'actions', 'actors'));
    }
}
