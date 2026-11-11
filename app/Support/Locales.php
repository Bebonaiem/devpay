<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Content/UI locales: built-ins from config plus admin-enabled extras
 * (stored in settings so new languages need zero code changes).
 */
class Locales
{
    /**
     * @return array<string, array{name: string, rtl: bool}>
     */
    public static function all(): array
    {
        $locales = config('devliopay.supported_locales', ['ar' => ['name' => 'العربية', 'rtl' => true]]);

        $extras = json_decode((string) Setting::get('locales.extra', '[]'), true) ?: [];
        $available = config('devliopay.extra_locales', []);

        foreach ($extras as $code) {
            if (isset($available[$code]) && ! isset($locales[$code])) {
                $locales[$code] = $available[$code];
            }
        }

        return $locales;
    }

    /** @return array<int, string> */
    public static function codes(): array
    {
        return array_keys(static::all());
    }

    /** @return array<string, array{name: string, rtl: bool}> */
    public static function availableExtras(): array
    {
        $enabled = static::codes();

        return collect(config('devliopay.extra_locales', []))
            ->reject(fn ($meta, $code) => in_array($code, $enabled, true))
            ->all();
    }

    public static function isRtl(?string $locale = null): bool
    {
        $locale ??= app()->getLocale();

        return (bool) (static::all()[$locale]['rtl'] ?? false);
    }

    public static function defaultContentLocale(): string
    {
        $default = Setting::get('locales.default', (string) config('devliopay.default_content_locale', 'ar'));

        return in_array($default, static::codes(), true) ? $default : 'ar';
    }

    /**
     * Pick the best translation with fallbacks:
     * requested → content default → en → first available.
     *
     * @param  array<string, mixed>|null  $map
     */
    public static function pick(?array $map, ?string $locale = null): ?string
    {
        $map ??= [];
        $map = array_filter($map, fn ($v) => $v !== null && $v !== '');
        $locale ??= app()->getLocale();

        foreach ([$locale, static::defaultContentLocale(), 'en'] as $try) {
            if (isset($map[$try])) {
                return (string) $map[$try];
            }
        }

        $first = reset($map);

        return $first === false ? null : (string) $first;
    }
}
