<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CancellationRequest extends Model
{
    public const REASONS = ['too_expensive', 'not_needed', 'switching', 'performance', 'support', 'other'];

    protected $fillable = ['service_id', 'user_id', 'reason', 'note', 'status', 'decided_at'];

    protected $casts = ['decided_at' => 'datetime'];

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
