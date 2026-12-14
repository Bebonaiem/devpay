<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebhookEndpoint extends Model
{
    public const EVENTS = [
        'invoice.paid',
        'invoice.created',
        'service.created',
        'service.suspended',
        'service.unsuspended',
        'service.terminated',
        'service.transferred',
        'ticket.created',
        'ticket.reply',
        'ticket.reopened',
    ];

    protected $fillable = [
        'user_id', 'name', 'url', 'secret', 'events', 'active',
        'last_status', 'last_delivered_at',
    ];

    protected $casts = [
        'events' => 'array',
        'active' => 'boolean',
        'last_delivered_at' => 'datetime',
    ];

    protected $hidden = ['secret'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class)->latest();
    }
}
