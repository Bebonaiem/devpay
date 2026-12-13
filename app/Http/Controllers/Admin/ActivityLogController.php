<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\EmailLog;

class ActivityLogController extends Controller
{
    public function index()
    {
        $logs = ActivityLog::query()->with('actor')->latest()->paginate(30);
        $emailLogs = EmailLog::query()->with('user')->latest()->paginate(20, ['*'], 'emails');

        return view('admin.logs.index', compact('logs', 'emailLogs'));
    }
}
