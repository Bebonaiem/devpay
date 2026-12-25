<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\EmailLog;
use Illuminate\Http\Request;

class EmailLogController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $q = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));
        $event = trim((string) $request->query('event', ''));

        $logs = EmailLog::query()
            ->with('user')
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('to_email', 'like', "%{$q}%")
                        ->orWhere('subject', 'like', "%{$q}%")
                        ->orWhere('event', 'like', "%{$q}%")
                        ->orWhere('error', 'like', "%{$q}%");
                });
            })
            ->when(in_array($status, ['sent', 'failed'], true), fn ($query) => $query->where('status', $status))
            ->when($event !== '', fn ($query) => $query->where('event', $event))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $events = EmailLog::query()
            ->whereNotNull('event')
            ->where('event', '!=', '')
            ->distinct()
            ->orderBy('event')
            ->pluck('event');

        $stats = [
            'total' => EmailLog::query()->count(),
            'sent' => EmailLog::query()->where('status', 'sent')->count(),
            'failed' => EmailLog::query()->where('status', 'failed')->count(),
            'last_24h' => EmailLog::query()->where('created_at', '>=', now()->subDay())->count(),
        ];

        return view('admin.email-logs.index', compact('logs', 'events', 'stats'));
    }

    public function destroy(EmailLog $emailLog)
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        $emailLog->delete();
        ActivityLog::record('email_log.deleted', $emailLog);

        return back()->with('status', __('Email log entry deleted.'));
    }
}
