<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ServerInstance extends Model
{
    use SoftDeletes;

    protected $fillable = ['extension', 'name', 'enabled', 'settings'];

    protected $casts = [
        'enabled' => 'boolean',
        'settings' => 'encrypted:array',
    ];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'server_instance_id');
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class, 'server_instance_id');
    }

    public function configValue(string $field, ?string $default = null): ?string
    {
        $value = ($this->settings ?? [])[$field] ?? null;

        return $value === null ? $default : (string) $value;
    }
}
