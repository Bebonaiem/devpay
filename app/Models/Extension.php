<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Extension extends Model
{
    use SoftDeletes;

    protected $fillable = ['type', 'extension', 'name', 'enabled', 'settings'];

    protected $casts = [
        'enabled' => 'boolean',
        'settings' => 'encrypted:array',
    ];

    public function configValue(string $field, ?string $default = null): ?string
    {
        $value = ($this->settings ?? [])[$field] ?? null;

        return $value === null ? $default : (string) $value;
    }
}
