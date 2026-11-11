<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaff
{
    /**
     * @param  string  ...$roles  Allowed roles, e.g. admin or admin,support
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        $roles = $roles === [] ? ['admin', 'support', 'accountant'] : $roles;

        abort_unless($user->hasAnyRole($roles), 403);

        // Optional policy: staff must enable 2FA before touching the panel.
        if (Setting::get('security.require_staff_2fa', '0') === '1'
            && ! $user->hasTwoFactor()
            && ! $request->routeIs('security.*', 'two-factor.*', 'logout')) {
            return redirect()->route('security.index')
                ->withErrors(['2fa' => __('Your role requires two-factor authentication. Enable it below to continue.')]);
        }

        return $next($request);
    }
}
