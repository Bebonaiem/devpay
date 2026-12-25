<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends Model
{
    public const DEPARTMENTS = ['billing', 'technical', 'sales', 'other'];

    protected $fillable = [
        'user_id', 'assigned_to', 'service_id', 'department', 'subject', 'priority', 'status',
        'first_staff_reply_at', 'closed_at', 'csat_rating', 'csat_comment',
    ];

    protected $casts = [
        'first_staff_reply_at' => 'datetime',
        'closed_at' => 'datetime',
        'csat_rating' => 'integer',
    ];

    public function firstResponseMinutes(): ?int
    {
        if (! $this->first_staff_reply_at || ! $this->created_at) {
            return null;
        }

        return max(0, (int) round($this->created_at->diffInMinutes($this->first_staff_reply_at)));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(TicketReply::class)->oldest();
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', ['open', 'client-reply']);
    }
}
