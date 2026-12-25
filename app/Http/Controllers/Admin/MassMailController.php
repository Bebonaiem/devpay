<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\DevliopayMail;
use App\Models\ActivityLog;
use App\Models\EmailLog;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class MassMailController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        $products = Product::query()->orderBy('sort')->get(['id', 'name', 'slug']);
        $counts = [
            'all_verified' => User::query()->whereNotNull('email_verified_at')->whereNull('banned_at')->count(),
            'active_services' => User::query()->whereNotNull('email_verified_at')->whereNull('banned_at')
                ->whereHas('services', fn ($q) => $q->where('status', 'active'))->count(),
        ];

        $history = ActivityLog::query()
            ->with('actor')
            ->where('action', 'mass_mail.sent')
            ->latest()
            ->limit(15)
            ->get();

        return view('admin.mass-mail.index', compact('products', 'counts', 'history'));
    }

    public function send(Request $request)
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $data = $request->validate([
            'audience' => ['required', 'string', 'in:all_verified,active_services,product'],
            'product_id' => ['nullable', 'required_if:audience,product', 'integer', 'exists:products,id'],
            'subject' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
            'action_label' => ['nullable', 'string', 'max:80'],
            'action_url' => ['nullable', 'url', 'max:1000'],
        ]);

        $query = User::query()->whereNotNull('email_verified_at')->whereNull('banned_at');

        if ($data['audience'] === 'active_services') {
            $query->whereHas('services', fn ($q) => $q->where('status', 'active'));
        } elseif ($data['audience'] === 'product' && ! empty($data['product_id'])) {
            $pid = (int) $data['product_id'];
            $query->whereHas('services', fn ($q) => $q->where('product_id', $pid)->whereIn('status', ['active', 'suspended']));
        }

        $sent = 0;
        $failed = 0;
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R+/', $data['body']) ?: [])));

        $query->chunkById(100, function ($users) use ($data, $lines, &$sent, &$failed) {
            foreach ($users as $user) {
                try {
                    $mail = new DevliopayMail(
                        subjectLine: $data['subject'],
                        title: $data['title'],
                        lines: $lines,
                        actionUrl: ! empty($data['action_url']) ? $data['action_url'] : null,
                        actionLabel: ! empty($data['action_label']) ? $data['action_label'] : null,
                        tag: 'BROADCAST',
                        greeting: __('Hi :name,', ['name' => strtok($user->name, ' ') ?: $user->name], $user->lang ?: 'en'),
                        mailLocale: $user->lang ?: 'en',
                    );

                    Mail::to($user->email)->send($mail);
                    EmailLog::query()->create([
                        'user_id' => $user->id,
                        'to_email' => $user->email,
                        'subject' => $data['subject'],
                        'event' => 'mass_mail',
                        'status' => 'sent',
                    ]);
                    $sent++;
                } catch (\Throwable $e) {
                    EmailLog::query()->create([
                        'user_id' => $user->id,
                        'to_email' => $user->email,
                        'subject' => $data['subject'],
                        'event' => 'mass_mail',
                        'status' => 'failed',
                        'error' => mb_substr($e->getMessage(), 0, 500),
                    ]);
                    $failed++;
                }
            }
        });

        ActivityLog::record('mass_mail.sent', null, [
            'audience' => $data['audience'],
            'product_id' => $data['product_id'] ?? null,
            'subject' => $data['subject'],
            'sent' => $sent,
            'failed' => $failed,
        ]);

        return back()->with('status', __('Broadcast queued: :sent sent, :failed failed.', ['sent' => $sent, 'failed' => $failed]));
    }
}
