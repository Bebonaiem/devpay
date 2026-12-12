<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locales = Locales::codes();

        $explicit = $request->has('lang') && in_array($request->string('lang')->toString(), $locales, true);

        if ($explicit) {
            session(['locale' => $request->string('lang')->toString()]);
        }

        $locale = session('locale', $request->user()?->lang ?? config('app.locale', 'en'));

        if (! in_array($locale, $locales, true)) {
            $locale = Locales::defaultContentLocale();
        }

        app()->setLocale($locale);

        // Persist only an explicit switch (?lang=...): deriving the locale
        // from session/config must not silently rewrite the user's stored
        // preference on ordinary page loads.
        if ($explicit && $request->user() && $request->user()->lang !== $locale) {
            $request->user()->forceFill(['lang' => $locale])->saveQuietly();
        }

        return $next($request);
    }
}
