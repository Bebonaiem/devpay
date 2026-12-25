<?php

namespace App\Http\Controllers;

use App\Models\Login;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class VerificationController extends Controller
{
    public function show(Request $request)
    {
        return view('auth.verify', ['email' => $request->query('email', old('email', ''))]);
    }

    public function verify(Request $request, NotificationService $notifications)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'string', 'size:6'],
        ]);

        $user = User::query()->where('email', $data['email'])->first();

        if (! $user || ! $user->verificationCodeValid($data['code'])) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['code' => __('Wrong or expired code. Check your inbox or request a new one.')]);
        }

        $user->markEmailVerified();

        $notifications->send('user.welcome', $user);

        if ($user->hasTwoFactor()) {
            session(['2fa:user_id' => $user->id, '2fa:remember' => false]);

            return redirect()->route('two-factor.challenge');
        }

        Auth::login($user);
        $request->session()->regenerate();
        CartController::restoreFor($user);

        Login::query()->create([
            'user_id' => $user->id, 'ip' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 500),
        ]);

        return redirect()->intended(
            $user->isStaff() ? route('admin.dashboard') : route('dashboard')
        );
    }

    public function resend(Request $request, NotificationService $notifications)
    {
        $data = $request->validate(['email' => ['required', 'email']]);

        $user = User::query()->where('email', $data['email'])->first();

        // Always respond the same way — never reveal whether the email exists.
        if ($user && ! $user->isVerified()) {
            $code = $user->issueVerificationCode();
            $notifications->send('user.verify', $user, ['code' => $code]);
        }

        return back()->withInput($request->only('email'))
            ->with('status', __('If the email is registered and unverified, a fresh code is on its way.'));
    }
}
