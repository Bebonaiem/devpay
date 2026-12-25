<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Login;
use App\Services\NotificationService;
use App\Services\SocialLoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class SocialAuthController extends Controller
{
    public function redirect(Request $request, string $provider, SocialLoginService $social): RedirectResponse
    {
        if ($social->credentials($provider) === null) {
            return $this->failed(__('Social login is not available right now.'));
        }

        $state = Str::random(40);
        session(['social_state_'.$provider => $state]);

        return redirect()->away($social->authorizationUrl($provider, route('social.callback', $provider), $state));
    }

    public function callback(Request $request, string $provider, SocialLoginService $social): RedirectResponse
    {
        if ($social->credentials($provider) === null) {
            return $this->failed(__('Social login is not available right now.'));
        }

        $expected = session()->pull('social_state_'.$provider);
        $given = (string) $request->query('state', '');

        if (! is_string($expected) || $expected === '' || ! hash_equals($expected, $given)) {
            return $this->failed(__('Social sign-in failed. Please try again.'));
        }

        $code = (string) $request->query('code', '');

        if ($code === '') {
            return $this->failed(__('Social sign-in failed. Please try again.'));
        }

        $redirectUri = route('social.callback', $provider);
        $accessToken = $social->exchangeCode($provider, $code, $redirectUri);
        $profile = $accessToken ? $social->fetchProfile($provider, $accessToken) : null;

        if ($profile === null) {
            return $this->failed(__('Social sign-in failed. Please try again.'));
        }

        $result = $social->resolveUser($provider, $profile, session('referral_code'));

        if ($result['status'] === 'conflict') {
            return $this->failed(__('This email already has an account. Log in with your password to link social sign-in.'));
        }

        if ($result['status'] === 'no_email' || ! $result['user']) {
            return $this->failed(__('We could not get an email from the provider. Try another sign-in method.'));
        }

        $user = $result['user'];

        // Mirror the password registration flow: an unverified email
        // must confirm via the emailed code before first sign-in.
        if ($result['created'] && ! $user->email_verified_at) {
            $code = $user->issueVerificationCode();
            app(NotificationService::class)->send('user.verify', $user, ['code' => $code]);

            return redirect()->route('verification.notice', ['email' => $user->email])
                ->with('status', __('Account created. Enter the code we emailed you.'));
        }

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

        ActivityLog::record('user.social_login', $user, ['provider' => $provider]);

        return redirect()->intended(
            $user->isStaff() ? route('admin.dashboard') : route('dashboard')
        );
    }

    protected function failed(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['social' => $message]);
    }
}
