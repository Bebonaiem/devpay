<?php

namespace App\Http\Controllers;

use App\Models\Login;
use App\Models\Referral;
use App\Models\Setting;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::validate($credentials)) {
            return back()->withErrors(['email' => __('Invalid credentials.')])->onlyInput('email');
        }

        $user = User::query()->where('email', $credentials['email'])->firstOrFail();

        if ($user->isBanned()) {
            $msg = $user->ban_reason
                ? __('Your account has been suspended: :reason', ['reason' => $user->ban_reason])
                : __('Your account has been suspended.');

            return back()->withErrors(['email' => $msg])->onlyInput('email');
        }

        if (! $user->isVerified()) {
            if (! $user->email_code || ($user->email_code_expires_at && $user->email_code_expires_at->isPast())) {
                $code = $user->issueVerificationCode();
                app(NotificationService::class)->send('user.verify', $user, ['code' => $code]);
            }

            return redirect()->route('verification.notice', ['email' => $user->email])
                ->with('status', __('Your email is not verified yet. Enter the code we sent you.'));
        }

        Auth::attempt($credentials, $request->boolean('remember'));
        $request->session()->regenerate();
        CartController::restoreFor(auth()->user());

        $user = auth()->user();

        if ($user->hasTwoFactor()) {
            session(['2fa:user_id' => $user->id, '2fa:remember' => $request->boolean('remember')]);
            Auth::logout();

            return redirect()->route('two-factor.challenge');
        }

        Login::query()->create([
            'user_id' => $user->id, 'ip' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 500),
        ]);

        return redirect()->intended(
            auth()->user()->isStaff() ? route('admin.dashboard') : route('dashboard')
        );
    }

    public function showRegister(Request $request)
    {
        if ($request->has('ref')) {
            session(['referral_code' => $request->string('ref')->toString()]);
        }

        return view('auth.register');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'country' => ['nullable', 'string', 'in:'.implode(',', array_keys(config('devliopay.countries', [])))],
            'cf-turnstile-response' => ['nullable', 'string'],
        ]);

        if ($secret = Setting::get('site.turnstile_secret')) {
            try {
                $ok = Http::asForm()->timeout(10)->post(
                    'https://challenges.cloudflare.com/turnstile/v0/siteverify',
                    [
                        'secret' => $secret,
                        'response' => (string) $request->input('cf-turnstile-response', ''),
                        'remoteip' => $request->ip(),
                    ]
                )->json('success', false);
            } catch (ConnectionException $e) {
                report($e);
                $ok = false;
            }

            if (! $ok) {
                return back()->withErrors(['captcha' => __('Captcha check failed. Please try again.')])->onlyInput('email');
            }
        }

        $referrer = null;

        if (session('referral_code')) {
            $referrer = User::query()->where('referral_code', session('referral_code'))->first();
        }

        $user = User::query()->create([
            'name' => trim($data['first_name'].' '.$data['last_name']),
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'country' => $data['country'] ?? null,
            'lang' => app()->getLocale(),
            'referral_code' => strtoupper(Str::random(8)),
            'referred_by' => $referrer?->id,
            'password_set_by_user' => true,
        ]);

        $user->assignRole('client');

        if ($referrer) {
            Referral::query()->create([
                'referrer_id' => $referrer->id,
                'referred_id' => $user->id,
            ]);
            session()->forget('referral_code');
        }

        $code = $user->issueVerificationCode();
        app(NotificationService::class)->send('user.verify', $user, ['code' => $code]);

        return redirect()->route('verification.notice', ['email' => $user->email])
            ->with('status', __('Account created. Enter the code we emailed you.'));
    }

    public function logout(Request $request)
    {
        if ($request->user()) {
            CartController::persistFor($request->user());
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
