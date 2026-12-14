<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebhookDelivery extends Model
{
    protected $fillable = [
        'webhook_endpoint_id', 'event', 'payload', 'status_code', 'success', 'error',
    ];

    protected $casts = [
        'success' => 'boolean',
        'status_code' => 'integer',
        'payload' => 'array',
    ];

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id');
    }
}
