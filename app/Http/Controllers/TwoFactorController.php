<?php

namespace App\Http\Controllers;

use App\Models\Login;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorController extends Controller
{
    protected function google(): Google2FA
    {
        return new Google2FA;
    }

    /**
     * Show the setup page: QR code (or manual key) for the authenticator app.
     */
    public function setup(Request $request)
    {
        $user = $request->user();

        if ($user->hasTwoFactor()) {
            return redirect()->route('security.index');
        }

        if (! $user->two_factor_secret) {
            $user->forceFill(['two_factor_secret' => $this->google()->generateSecretKey()])->save();
        }

        $otpauth = $this->google()->getQRCodeUrl(
            config('app.name'),
            $user->email,
            $user->two_factor_secret
        );

        $qr = null;

        try {
            $renderer = new ImageRenderer(
                new RendererStyle(220),
                new SvgImageBackEnd
            );
            $qr = (new Writer($renderer))->writeString($otpauth);
        } catch (\Throwable) {
            $qr = null;
        }

        return view('security.setup', [
            'qr' => $qr,
            'manualKey' => $user->two_factor_secret,
        ]);
    }

    public function confirm(Request $request)
    {
        $request->validate(['code' => ['required', 'string']]);

        $user = $request->user()->fresh();

        abort_unless($user->two_factor_secret && ! $user->hasTwoFactor(), 422);

        $valid = $this->google()->verifyKey($user->two_factor_secret, $request->string('code')->toString());

        if (! $valid) {
            return back()->withErrors(['code' => __('Wrong code. Try again.')]);
        }

        $codes = collect(range(1, 8))->map(fn () => strtoupper(Str::random(10)))->all();

        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $codes,
        ])->save();

        return view('security.recovery', ['codes' => $codes]);
    }

    public function disable(Request $request)
    {
        $request->validate(['password' => ['required', 'current_password']]);

        $request->user()->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
        ])->save();

        return back()->with('status', __('Two-factor authentication disabled.'));
    }

    /**
     * Second step after password login when 2FA is enabled.
     */
    public function challenge()
    {
        abort_unless(session()->has('2fa:user_id'), 403);

        return view('auth.two-factor');
    }

    public function verifyChallenge(Request $request)
    {
        $request->validate(['code' => ['required', 'string']]);

        $user = User::query()->find(session('2fa:user_id'));
        abort_unless($user && $user->hasTwoFactor(), 403);

        $code = preg_replace('/\s+/', '', $request->string('code')->toString());
        $ok = false;

        if (strlen($code) === 6) {
            $ok = $this->google()->verifyKey($user->two_factor_secret, $code);
        } else {
            // Recovery code: single use.
            $codes = $user->two_factor_recovery_codes ?? [];
            $key = array_search(strtoupper($code), $codes, true);

            if ($key !== false) {
                unset($codes[$key]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();
                $ok = true;
            }
        }

        if (! $ok) {
            return back()->withErrors(['code' => __('Wrong code. Try again.')]);
        }

        session()->forget('2fa:user_id');
        $remember = (bool) session()->pull('2fa:remember', false);

        Auth::login($user, $remember);
        $request->session()->regenerate();
        CartController::restoreFor($user);

        Login::query()->create([
            'user_id' => $user->id, 'ip' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 500),
        ]);

        return redirect()->intended(
            $user->isStaff() ? route('admin.dashboard') : route('dashboard')
        );
    }
}
