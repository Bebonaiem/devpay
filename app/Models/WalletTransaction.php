<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class WalletTransaction extends Model
{
    public const REASON_TOPUP = 'topup';

    public const REASON_PURCHASE = 'purchase';

    public const REASON_REFERRAL = 'referral';

    public const REASON_REFUND = 'refund';

    public const REASON_ADJUST = 'adjust';

    protected $fillable = [
        'user_id', 'amount', 'balance_after', 'currency', 'reason', 'ref_type', 'ref_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'balance_after' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ref(): MorphTo
    {
        return $this->morphTo();
    }
}
