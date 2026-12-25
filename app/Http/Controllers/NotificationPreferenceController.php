<?php

namespace App\Http\Controllers;

use App\Models\NotificationPreference;
use App\Models\NotificationTemplate;
use Illuminate\Http\Request;

class NotificationPreferenceController extends Controller
{
    public function index(Request $request)
    {
        $templates = NotificationTemplate::query()->where('active', true)->orderBy('event')->get();
        $prefs = $request->user()->notificationPreferences()->get()->keyBy('event');

        return view('notifications.index', compact('templates', 'prefs'));
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'prefs' => ['nullable', 'array'],
            'prefs.*.event' => ['required', 'string', 'exists:notification_templates,event'],
            'prefs.*.mail' => ['nullable', 'boolean'],
            'prefs.*.channels' => ['nullable', 'boolean'],
        ]);

        foreach ($data['prefs'] ?? [] as $row) {
            NotificationPreference::query()->updateOrCreate(
                ['user_id' => $request->user()->id, 'event' => $row['event']],
                [
                    'mail_enabled' => (bool) ($row['mail'] ?? false),
                    'channels_enabled' => (bool) ($row['channels'] ?? false),
                ]
            );
        }

        return back()->with('status', __('Notification preferences saved.'));
    }
}
