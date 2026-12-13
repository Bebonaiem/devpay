<?php

namespace App\Http\Controllers;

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

        return view('security.index', compact('user', 'logins'));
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
            'current_password' => ['required', 'current_password'],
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
