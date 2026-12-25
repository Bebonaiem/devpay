<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SecurityController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $logins = $user->logins()->take(10)->get();

        $sessions = collect();

        try {
            $sessions = DB::table('sessions')
                ->where('user_id', $user->id)
                ->orderByDesc('last_activity')
                ->get();
        } catch (\Throwable) {
            // Session driver is not database-backed — no live sessions to list.
        }

        return view('security.index', compact('user', 'logins', 'sessions'));
    }

    /** Revoke one other signed-in session/device. */
    public function revokeSession(Request $request, string $sessionId)
    {
        if ($sessionId === $request->session()->getId()) {
            return back()->withErrors(['session' => __('You cannot revoke the current session here. Use sign out instead.')]);
        }

        try {
            $deleted = DB::table('sessions')
                ->where('user_id', $request->user()->id)
                ->where('id', $sessionId)
                ->delete();
        } catch (\Throwable) {
            $deleted = 0;
        }

        abort_unless($deleted > 0, 404);

        ActivityLog::record('session.revoked', null, ['session_id' => $sessionId]);

        return back()->with('status', __('Session revoked.'));
    }

    /**
     * Change the account email: requires the current password, resets
     * verification, revokes tokens/sessions, and signs the user out so
     * the new address is confirmed via the emailed code (same flow as
     * registration) before they can get back in.
     */
    public function updateEmail(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
                Rule::notIn([$user->email]),
            ],
            'current_password' => $user->canSkipPasswordConfirmation()
                ? ['nullable', 'string']
                : ['required', 'current_password'],
        ]);

        $user->forceFill([
            'email' => strtolower(trim($data['email'])),
            'email_verified_at' => null,
            'remember_token' => Str::random(60),
        ])->save();

        $user->tokens()->delete();

        $code = $user->issueVerificationCode();
        app(NotificationService::class)->send('user.verify', $user, ['code' => $code]);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('verification.notice', ['email' => $user->email])
            ->with('status', __('Email changed. Enter the code we emailed you.'));
    }

    /** Revoke every other session and API token; stay signed in here. */
    public function logoutAll(Request $request)
    {
        $user = $request->user();
        $currentSessionId = $request->session()->getId();

        $user->tokens()->delete();

        try {
            DB::table('sessions')
                ->where('user_id', $user->id)
                ->where('id', '!=', $currentSessionId)
                ->delete();
        } catch (\Throwable) {
            // Session driver may not be database-backed.
        }

        $request->session()->regenerate();

        return back()->with('status', __('Signed out everywhere else. This session stays active.'));
    }
}
