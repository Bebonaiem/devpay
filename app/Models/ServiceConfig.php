<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceConfig extends Model
{
    protected $fillable = ['service_id', 'config_option_id', 'label', 'value', 'price', 'setup_fee'];

    protected $casts = [
        'price' => 'decimal:2',
        'setup_fee' => 'decimal:2',
    ];

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(ConfigOption::class, 'config_option_id');
    }
}
