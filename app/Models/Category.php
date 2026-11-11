<?php

namespace App\Models;

use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $fillable = ['slug', 'name', 'active', 'sort'];

    protected $casts = [
        'name' => 'array',
        'active' => 'boolean',
    ];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function name(?string $locale = null): string
    {
        return (string) (Locales::pick($this->name, $locale) ?? '');
    }
}
