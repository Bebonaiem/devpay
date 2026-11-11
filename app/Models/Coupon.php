<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Coupon extends Model
{
    protected $fillable = [
        'code', 'type', 'value', 'scope', 'product_id',
        'max_uses', 'used', 'max_uses_per_user', 'min_total', 'starts_at', 'expires_at', 'active',
        'recurring',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'min_total' => 'decimal:2',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'active' => 'boolean',
        'recurring' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Extra products covered by a product-scoped coupon (multi-product).
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'coupon_product');
    }

    /**
     * All product ids covered when scope is "product".
     *
     * @return array<int>
     */
    public function coveredProductIds(): array
    {
        $ids = $this->products()->pluck('products.id')->all();

        if ($this->product_id) {
            $ids[] = (int) $this->product_id;
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    public function isUsable(): bool
    {
        if (! $this->active) {
            return false;
        }

        if ($this->max_uses !== null && $this->used >= $this->max_uses) {
            return false;
        }
        $now = now();

        if ($this->starts_at && $now->lt($this->starts_at)) {
            return false;
        }

        if ($this->expires_at && $now->gt($this->expires_at)) {
            return false;
        }

        return true;
    }

    public function hasExceededMaxUsesPerUser(int $userId): bool
    {
        if ($this->max_uses_per_user === null) {
            return false;
        }

        $used = Invoice::query()
            ->where('user_id', $userId)
            ->where('coupon_id', $this->id)
            ->where('status', Invoice::STATUS_PAID)
            ->count();

        return $used >= (int) $this->max_uses_per_user;
    }

    /**
     * @param  array<int, array{product_id: int, price: float}>  $lines
     */
    public function discountFor(array $lines, float $subtotal): float
    {
        if ($this->min_total !== null && $subtotal < (float) $this->min_total) {
            return 0;
        }

        $eligible = $subtotal;

        if ($this->scope === 'product') {
            $ids = $this->exists ? $this->coveredProductIds() : ($this->product_id ? [(int) $this->product_id] : []);
            $eligible = collect($lines)->whereIn('product_id', $ids)->sum('price');
        }

        if ($eligible <= 0) {
            return 0;
        }

        $discount = $this->type === 'percent'
            ? $eligible * (min((float) $this->value, 100) / 100)
            : min((float) $this->value, $eligible);

        return round(min($discount, $subtotal), 2);
    }
}
