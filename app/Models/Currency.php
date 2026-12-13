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
        'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'MGA',
        'PYG', 'RWF', 'UGX', 'UYU', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
    ];

    /**
     * Currencies with three decimal places (minor unit = 1/1000).
     *
     * @var array<int, string>
     */
    public const THREE_DECIMAL = [
        'BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND',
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
        $code = strtoupper((string) (Setting::get('site.currency', '') ?: ''));

        if ($code !== '' && static::cachedActive()->has($code)) {
            return $code;
        }

        // Fall back to the seeded/is_default flag, then the base currency.
        $flagged = static::cachedActive()->firstWhere('is_default', true);

        return $flagged ? strtoupper((string) $flagged->code) : static::baseCode();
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
     * Exchange rate for a code from ANY currency row (active or not), or
     * null when the code is unknown. Invoice freezing uses this so an
     * existing service keeps billing in its currency even if the admin
     * later deactivates that currency for new orders.
     */
    public static function rateFor(string $code): ?float
    {
        $code = strtoupper($code);

        if ($code === static::baseCode()) {
            return 1.0;
        }

        $row = static::cachedActive()->get($code)
            ?? static::query()->where('code', $code)->first();

        return $row ? (float) $row->rate : null;
    }

    /**
     * Convert an amount from base currency to this currency.
     */
    public function convert(float $amount): float
    {
        return round($amount * (float) $this->rate, static::exponent((string) $this->code));
    }

    /** Decimal digits of the minor unit: 0, 2 or 3 depending on currency. */
    public static function exponent(string $code): int
    {
        $code = strtoupper($code);

        if (in_array($code, self::ZERO_DECIMAL, true)) {
            return 0;
        }

        if (in_array($code, self::THREE_DECIMAL, true)) {
            return 3;
        }

        return 2;
    }

    /**
     * Convert a base-currency amount to a display code. Unknown or
     * inactive codes fall back to the base amount untouched.
     */
    public static function convertFromBase(float $baseAmount, string $code): float
    {
        $currency = static::cachedActive()->get(strtoupper($code));

        return $currency ? $currency->convert($baseAmount) : round($baseAmount, static::exponent(static::baseCode()));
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
            return round($displayAmount, static::exponent(static::baseCode()));
        }

        return round($displayAmount / $rate, static::exponent(static::baseCode()));
    }

    /**
     * Amount in gateway minor units (cents) for Stripe/PayPal integer APIs.
     * Zero-decimal currencies are sent as-is (¥1000 → 1000, not 100000).
     */
    public static function gatewayUnits(float $amount, string $code): int
    {
        return (int) round($amount * (10 ** static::exponent($code)));
    }

    /**
     * Amount string for PayPal's decimal `value` field.
     */
    public static function gatewayValue(float $amount, string $code): string
    {
        return number_format($amount, static::exponent($code), '.', '');
    }
}
