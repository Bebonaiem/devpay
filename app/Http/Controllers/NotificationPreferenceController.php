<?php

namespace App\Http\Controllers;

use App\Models\InAppNotification;
use App\Models\NotificationPreference;
use App\Models\NotificationTemplate;
use App\Models\Setting;
use App\Services\OutgoingWebhookService;
use Illuminate\Http\Request;

class NotificationPreferenceController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $templates = NotificationTemplate::query()->where('active', true)->orderBy('event')->get();
        $prefs = $user->notificationPreferences()->get()->keyBy('event');
        $inbox = $user->inAppNotifications()->paginate(20);
        $unreadCount = $user->inAppNotifications()->whereNull('read_at')->count();
        $telegramAvailable = (bool) Setting::get('notify.telegram_bot_token');

        return view('notifications.index', compact('templates', 'prefs', 'inbox', 'unreadCount', 'telegramAvailable'));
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

    /** Save the customer's personal Discord webhook / Telegram chat alert settings. */
    public function updateChannels(Request $request)
    {
        $data = $request->validate([
            'discord_webhook_url' => ['nullable', 'url', 'max:2000', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && $value !== '' && ! OutgoingWebhookService::isSafeUrl($value)) {
                    $fail(__('Webhook URL must point to a public HTTP(S) address.'));
                }
            }],
            'discord_alerts_enabled' => ['nullable', 'boolean'],
            'telegram_chat_id' => ['nullable', 'string', 'max:64', 'regex:/^-?\d+$/'],
            'telegram_alerts_enabled' => ['nullable', 'boolean'],
        ]);

        $request->user()->forceFill([
            'discord_webhook_url' => trim((string) ($data['discord_webhook_url'] ?? '')) ?: null,
            'discord_alerts_enabled' => $request->boolean('discord_alerts_enabled'),
            'telegram_chat_id' => trim((string) ($data['telegram_chat_id'] ?? '')) ?: null,
            'telegram_alerts_enabled' => $request->boolean('telegram_alerts_enabled'),
        ])->save();

        return back()->with('status', __('Chat alert settings saved.'));
    }

    public function markRead(Request $request, InAppNotification $notification)
    {
        abort_unless($notification->user_id === $request->user()->id, 403);
        $notification->update(['read_at' => now()]);

        return back();
    }

    public function markAllRead(Request $request)
    {
        $request->user()->inAppNotifications()->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('status', __('All notifications marked as read.'));
    }
}
