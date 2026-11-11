<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Currency extends Model
{
    protected $fillable = ['code', 'name', 'symbol', 'rate', 'active', 'is_default'];

    protected $casts = [
        'rate' => 'decimal:6',
        'active' => 'boolean',
        'is_default' => 'boolean',
    ];

    /**
     * Currencies Stripe/PayPal charge in the major unit (no ×100).
     * Source: Stripe "zero-decimal currencies" docs.
     *
     * @var array<int, string>
     */
    public const ZERO_DECIMAL = [
        'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA',
        'PYG', 'RWF', 'UGX', 'UYU', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
    ];

    /** Request-level memo of active currencies, keyed by code. */
    protected static ?Collection $activeMemo = null;

    protected static function booted(): void
    {
        static::saved(fn () => static::clearCache());
        static::deleted(fn () => static::clearCache());
    }

    public static function clearCache(): void
    {
        static::$activeMemo = null;
    }

    /**
     * Base currency: everything is stored and charged in this code.
     * Upper-cased so `usd` env values still match `USD` rows.
     */
    public static function baseCode(): string
    {
        return strtoupper((string) config('devliopay.base_currency', 'USD'));
    }

    /**
     * Default display currency for guests (admin picks it in Settings).
     * Falls back to the base code when unset or inactive.
     */
    public static function defaultDisplayCode(): string
    {
        $code = strtoupper((string) (Setting::get('site.currency', '') ?: static::baseCode()));

        return static::cachedActive()->has($code) ? $code : static::baseCode();
    }

    /**
     * Resolve which code prices should be displayed in:
     * session choice (if still active) → admin default → base.
     */
    public static function resolveDisplayCode(?string $code = null): string
    {
        if ($code === null || trim($code) === '') {
            $code = (string) session('currency', '');
        }

        $code = strtoupper(trim($code));

        if ($code !== '' && static::cachedActive()->has($code)) {
            return $code;
        }

        $default = static::defaultDisplayCode();

        if (static::cachedActive()->has($default)) {
            return $default;
        }

        return static::baseCode();
    }

    /**
     * Active currencies keyed by code. Memoized per request so
     * price lists (shop/home) don't run one query per row.
     *
     * @return Collection<string, static>
     */
    public static function cachedActive(): Collection
    {
        if (static::$activeMemo === null) {
            static::$activeMemo = static::query()
                ->where('active', true)
                ->orderBy('code')
                ->get()
                ->keyBy(fn (self $c) => strtoupper((string) $c->code));
        }

        return static::$activeMemo;
    }

    /**
     * Convert an amount from base currency to this currency.
     */
    public function convert(float $amount): float
    {
        return round($amount * (float) $this->rate, 2);
    }

    /**
     * Convert a base-currency amount to a display code. Unknown or
     * inactive codes fall back to the base amount untouched.
     */
    public static function convertFromBase(float $baseAmount, string $code): float
    {
        $currency = static::cachedActive()->get(strtoupper($code));

        return $currency ? $currency->convert($baseAmount) : round($baseAmount, 2);
    }

    /**
     * Convert a base-currency amount back to base from a display code.
     * Used when the visitor types an amount in their display currency
     * (e.g. wallet top-up) but storage/charging is always base.
     */
    public static function convertToBase(float $displayAmount, string $code): float
    {
        $currency = static::cachedActive()->get(strtoupper($code));
        $rate = $currency ? (float) $currency->rate : 0;

        if ($rate <= 0) {
            return round($displayAmount, 2);
        }

        return round($displayAmount / $rate, 2);
    }

    public static function isZeroDecimal(string $code): bool
    {
        return in_array(strtoupper($code), self::ZERO_DECIMAL, true);
    }

    /**
     * Amount in gateway minor units (cents) for Stripe/PayPal integer APIs.
     * Zero-decimal currencies are sent as-is (¥1000 → 1000, not 100000).
     */
    public static function gatewayUnits(float $amount, string $code): int
    {
        if (static::isZeroDecimal($code)) {
            return (int) round($amount);
        }

        return (int) round($amount * 100);
    }

    /**
     * Amount string for PayPal's decimal `value` field.
     */
    public static function gatewayValue(float $amount, string $code): string
    {
        if (static::isZeroDecimal($code)) {
            return (string) (int) round($amount);
        }

        return number_format($amount, 2, '.', '');
    }
}
