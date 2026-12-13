<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Invoice extends Model
{
    public const TYPE_ORDER = 'order';

    public const TYPE_RENEWAL = 'renewal';

    public const TYPE_UPGRADE = 'upgrade';

    public const TYPE_WALLET = 'wallet';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_OVERDUE = 'overdue';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REFUNDED = 'refunded';

    protected $fillable = [
        'user_id', 'order_id', 'service_id', 'type', 'status', 'number',
        'subtotal', 'setup_fee', 'discount', 'tax', 'total', 'currency',
        'coupon_id', 'due_date', 'paid_at', 'gateway', 'gateway_ref', 'gateway_instance_id', 'meta',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'setup_fee' => 'decimal:2',
        'discount' => 'decimal:2',
        'tax' => 'decimal:2',
        'total' => 'decimal:2',
        'due_date' => 'date',
        'paid_at' => 'datetime',
        'meta' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function snapshotRecord(): HasOne
    {
        return $this->hasOne(InvoiceSnapshot::class);
    }

    public function gatewayInstance(): BelongsTo
    {
        return $this->belongsTo(GatewayInstance::class);
    }

    public function isPayable(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_OVERDUE], true);
    }

    /**
     * Frozen payment-time snapshot (customer + totals), if the invoice is paid.
     * Falls back to live values when no snapshot was stored (old invoices).
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        if (is_array($this->meta ?? null) && isset($this->meta['snapshot']) && is_array($this->meta['snapshot'])) {
            return $this->meta['snapshot'];
        }

        return [
            'user' => [
                'name' => $this->user->name ?? null,
                'email' => $this->user->email ?? null,
                'country' => $this->user->country ?? null,
            ],
            'totals' => [
                'subtotal' => (float) $this->subtotal,
                'setup_fee' => (float) $this->setup_fee,
                'discount' => (float) $this->discount,
                'tax' => (float) $this->tax,
                'total' => (float) $this->total,
                'currency' => $this->currency,
            ],
            'paid_at' => $this->paid_at?->toIso8601String(),
            'gateway' => $this->gateway,
        ];
    }

    /**
     * This invoice's total expressed in the base currency: the frozen
     * base amount from creation time when recorded, otherwise converted
     * at the currency's current rate. For cross-currency aggregates
     * (stats, revenue) — charging always uses total + currency as-is.
     */
    public function baseTotal(): float
    {
        $frozenBase = $this->meta['fx']['base']['total'] ?? null;

        if (is_numeric($frozenBase)) {
            return (float) $frozenBase;
        }

        return Currency::convertToBase((float) $this->total, (string) $this->currency);
    }

    /**
     * Human-friendly sequential number (INV-2026-0001), falling back to #id.
     */
    public function displayNumber(): string
    {
        return $this->number ?? '#'.$this->id;
    }

    public static function nextNumber(): string
    {
        $year = now()->year;
        $prefix = "INV-{$year}-";

        // Max existing suffix + 1 (not COUNT): deleting an invoice must
        // not reissue its number or collide with a surviving later one.
        // BillingService retries on the unique constraint for races.
        $latest = static::query()
            ->where('number', 'like', $prefix.'%')
            ->orderByDesc('number')
            ->value('number');

        $seq = $latest ? ((int) substr((string) $latest, strlen($prefix))) + 1 : 1;

        return sprintf('INV-%s-%04d', $year, $seq);
    }
}
