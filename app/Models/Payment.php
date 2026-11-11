<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'invoice_id', 'gateway', 'txn_id', 'amount', 'currency', 'status', 'raw',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'raw' => 'array',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
