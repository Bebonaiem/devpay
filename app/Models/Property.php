<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Property extends Model
{
    protected $fillable = ['custom_property_id', 'propertyable_type', 'propertyable_id', 'value'];

    public function customProperty(): BelongsTo
    {
        return $this->belongsTo(CustomProperty::class, 'custom_property_id');
    }

    public function propertyable(): MorphTo
    {
        return $this->morphTo();
    }
}
