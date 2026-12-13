<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceSnapshot extends Model
{
    protected $fillable = [
        'invoice_id',
        'name',
        'properties',
        'bill_to',
        'tax_name',
        'tax_rate',
        'tax_country',
    ];

    protected $casts = [
        'properties' => 'array',
        'tax_rate' => 'decimal:2',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
