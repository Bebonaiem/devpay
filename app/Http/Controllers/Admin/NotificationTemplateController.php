<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\NotificationTemplate;
use Illuminate\Http\Request;

class NotificationTemplateController extends Controller
{
    public function index()
    {
        $templates = NotificationTemplate::query()->orderBy('event')->paginate(25);

        return view('admin.notifications.index', compact('templates'));
    }

    public function edit(NotificationTemplate $notificationTemplate)
    {
        return view('admin.notifications.form', ['template' => $notificationTemplate]);
    }

    public function update(Request $request, NotificationTemplate $notificationTemplate)
    {
        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string', 'max:5000'],
            'mail_enabled' => ['nullable', 'boolean'],
            'channels_enabled' => ['nullable', 'boolean'],
            'active' => ['nullable', 'boolean'],
        ]);

        $data['mail_enabled'] = $request->boolean('mail_enabled');
        $data['channels_enabled'] = $request->boolean('channels_enabled');
        $data['active'] = $request->boolean('active');

        $notificationTemplate->update($data);
        ActivityLog::record('notification-template.updated', $notificationTemplate, ['event' => $notificationTemplate->event]);

        return redirect()->route('admin.notifications.index')->with('status', __('Template updated.'));
    }
}
