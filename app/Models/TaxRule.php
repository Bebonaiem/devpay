<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxRule extends Model
{
    protected $fillable = ['country', 'name', 'rate', 'active'];

    protected $casts = [
        'rate' => 'decimal:2',
        'active' => 'boolean',
    ];
}
