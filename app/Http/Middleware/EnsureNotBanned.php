<?php

namespace App\Http\Middleware;

use App\Models\OAuthClient;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotBanned
{
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        $user = $actor instanceof OAuthClient ? $actor->user : $actor;

        if ($user instanceof User && $user->isBanned()) {
            $reason = $user->ban_reason;
            $message = $reason
                ? __('Your account has been suspended: :reason', ['reason' => $reason])
                : __('Your account has been suspended.');

            if ($request->hasSession()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson() || $actor instanceof OAuthClient) {
                return response()->json(['message' => $message], 403);
            }

            return redirect()->route('login')->withErrors(['email' => $message]);
        }

        return $next($request);
    }
}
