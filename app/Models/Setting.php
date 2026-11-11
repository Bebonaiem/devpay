<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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
            // Table may not exist yet (fresh install / migrations running).
            // Fall back to the raw value for rows written before encryption.
            try {
                $value = static::query()->where('key', $key)->value('value') ?? $default;
            } catch (\Throwable) {
                return $default;
            }
        }

        static::$cache[$key] = $value;

        return $value;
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
