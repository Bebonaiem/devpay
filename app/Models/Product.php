<?php

namespace App\Models;

use App\Services\ThemeService;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Product extends Model
{
    protected $fillable = [
        'slug', 'image', 'category_id', 'name', 'description',
        'server_type', 'server_instance_id', 'settings', 'setup_fee', 'active', 'featured', 'sort', 'stock',
    ];

    protected $casts = [
        'name' => 'array',
        'description' => 'array',
        'settings' => 'array',
        'setup_fee' => 'decimal:2',
        'active' => 'boolean',
        'featured' => 'boolean',
    ];

    public function prices(): HasMany
    {
        return $this->hasMany(ProductPrice::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function serverInstance(): BelongsTo
    {
        return $this->belongsTo(ServerInstance::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function customValues(): MorphMany
    {
        return $this->morphMany(Property::class, 'propertyable');
    }

    /**
     * Stored custom-field values keyed by field name.
     *
     * @return array<string, string>
     */
    public function customFieldValues(): array
    {
        $map = [];

        foreach ($this->customValues()->with('customProperty')->get() as $row) {
            if ($row->customProperty) {
                $map[$row->customProperty->name] = (string) ($row->value ?? '');
            }
        }

        return $map;
    }

    /**
     * Display-ready custom fields (label => value) for the storefront.
     *
     * @return array<int, array{label: string, value: string}>
     */
    public function customFieldDisplay(): array
    {
        $out = [];

        foreach ($this->customValues()->with('customProperty')->get() as $row) {
            if ($row->customProperty && filled($row->value)) {
                $out[] = ['label' => $row->customProperty->label, 'value' => (string) $row->value];
            }
        }

        return $out;
    }

    public function configOptions(): BelongsToMany
    {
        return $this->belongsToMany(ConfigOption::class, 'config_option_product')
            ->where('config_options.active', true)
            ->orderBy('config_options.sort');
    }

    public function name(?string $locale = null): string
    {
        return (string) (Locales::pick($this->name, $locale) ?? '');
    }

    public function description(?string $locale = null): ?string
    {
        return Locales::pick($this->description, $locale);
    }

    public function priceFor(string $cycle): ?ProductPrice
    {
        return $this->prices->firstWhere('cycle', $cycle);
    }

    /**
     * Public URL of the product image: the uploaded image when one
     * exists, otherwise the bundled theme artwork named for this slug
     * under the default theme's img/products folder, else null.
     */
    public function imageUrl(): ?string
    {
        if ($this->image) {
            // Return a request-relative path so uploaded images load on
            // any host/port (localhost, 127.0.0.1, LAN IP, reverse proxy).
            return '/storage/'.ltrim($this->image, '/');
        }

        foreach (['webp', 'png', 'jpg'] as $ext) {
            $path = "img/products/{$this->slug}.{$ext}";
            if (is_file(base_path('themes/default/assets/'.$path))) {
                return app(ThemeService::class)->asset($path);
            }
        }

        return null;
    }
}
