<?php

namespace App\Models;

use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConfigOption extends Model
{
    public const TYPES = ['select', 'number', 'checkbox'];

    protected $fillable = ['name', 'description', 'type', 'values', 'required', 'active', 'sort'];

    protected $casts = [
        'name' => 'array',
        'description' => 'array',
        'values' => 'array',
        'required' => 'boolean',
        'active' => 'boolean',
    ];

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'config_option_product');
    }

    public function serviceConfigs(): HasMany
    {
        return $this->hasMany(ServiceConfig::class);
    }

    public function name(?string $locale = null): ?string
    {
        return Locales::pick($this->name ?? [], $locale);
    }

    public function description(?string $locale = null): ?string
    {
        return Locales::pick($this->description ?? [], $locale);
    }

    /**
     * Price a chosen value. Returns [price, setup, label].
     *
     * @return array{price: float, setup: float, label: string}
     */
    public function priceFor(mixed $value): array
    {
        $values = $this->values ?? [];

        if ($this->type === 'checkbox') {
            $checked = filter_var($value, FILTER_VALIDATE_BOOLEAN);

            if (! $checked) {
                return ['price' => 0, 'setup' => 0, 'label' => __('No')];
            }

            return [
                'price' => (float) ($values['price'] ?? 0),
                'setup' => (float) ($values['setup'] ?? 0),
                'label' => __('Yes'),
            ];
        }

        if ($this->type === 'number') {
            abort_if((int) $value < 0, 422, __('Invalid quantity for :name.', ['name' => $this->name() ?? 'option']));

            $qty = (int) $value;
            $min = (int) ($values['min'] ?? 0);
            $rawMax = (int) ($values['max'] ?? 0);
            $max = $rawMax > 0 ? $rawMax : PHP_INT_MAX;

            abort_if($qty < $min || $qty > $max, 422, __('Invalid quantity for :name.', ['name' => $this->name() ?? 'option']));

            return [
                'price' => round($qty * (float) ($values['price_per_unit'] ?? 0), 2),
                'setup' => round($qty * (float) ($values['setup_per_unit'] ?? 0), 2),
                'label' => (string) $qty,
            ];
        }

        // select
        foreach ($values as $item) {
            if ((string) ($item['key'] ?? '') === (string) $value) {
                return [
                    'price' => (float) ($item['price'] ?? 0),
                    'setup' => (float) ($item['setup'] ?? 0),
                    'label' => (string) ($item['label'] ?? $value),
                ];
            }
        }

        abort(422, __('Invalid choice for :name.', ['name' => $this->name() ?? 'option']));
    }
}
