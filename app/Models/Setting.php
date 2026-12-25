<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class Setting extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    protected $casts = [
        'value' => 'encrypted',
    ];

    /** @var array<string, string|null> */
    protected static array $cache = [];

    public static function get(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, static::$cache)) {
            return static::$cache[$key];
        }

        try {
            $model = static::query()->where('key', $key)->first();
            $value = $model?->value ?? $default;
        } catch (\Throwable) {
            // Table may not exist yet (fresh install / migrations running),
            // or decryption failed. Only legacy *plaintext* rows (written
            // before the encrypted cast) may fall back to the raw value:
            // a real encrypted payload that no longer decrypts (rotated
            // APP_KEY / corruption) must fail closed, not leak ciphertext
            // into gateway/mail config where it fails silently downstream.
            try {
                // Raw query-builder read: the Eloquent builder's value()
                // hydrates the model and would re-trigger the encrypted
                // cast (and the same DecryptException) inside this catch.
                $raw = DB::table('settings')->where('key', $key)->value('value');

                if ($raw === null) {
                    $value = $default;
                } elseif (static::looksEncrypted((string) $raw)) {
                    Log::error('Setting value could not be decrypted', ['key' => $key]);

                    return $default;
                } else {
                    $value = (string) $raw;
                }
            } catch (\Throwable) {
                return $default;
            }
        }

        static::$cache[$key] = $value;

        return $value;
    }

    protected static function looksEncrypted(string $value): bool
    {
        $decoded = base64_decode($value, true);

        if ($decoded === false) {
            return false;
        }

        $json = json_decode($decoded, true);

        return is_array($json) && isset($json['iv'], $json['value'], $json['mac']);
    }

    public static function set(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        static::$cache[$key] = $value;
    }

    public static function flushCache(): void
    {
        static::$cache = [];
    }
}
