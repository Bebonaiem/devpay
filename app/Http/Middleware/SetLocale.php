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

        if ($request->has('lang') && in_array($request->string('lang')->toString(), $locales, true)) {
            session(['locale' => $request->string('lang')->toString()]);
        }

        $locale = session('locale', $request->user()?->lang ?? config('app.locale', 'en'));

        if (! in_array($locale, $locales, true)) {
            $locale = Locales::defaultContentLocale();
        }

        app()->setLocale($locale);

        if ($request->user() && $request->user()->lang !== $locale) {
            $request->user()->forceFill(['lang' => $locale])->saveQuietly();
        }

        return $next($request);
    }
}
