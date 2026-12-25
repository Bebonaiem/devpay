<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Service extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_TERMINATED = 'terminated';

    protected $fillable = [
        'user_id', 'product_id', 'order_item_id', 'coupon_id', 'cycle', 'currency', 'auto_renew', 'status',
        'server_type', 'server_instance_id', 'ptero_server_id', 'ptero_user_id', 'properties',
        'expires_at', 'suspended_at', 'terminated_at',
    ];

    protected $casts = [
        'auto_renew' => 'boolean',
        'properties' => 'array',
        'expires_at' => 'datetime',
        'suspended_at' => 'datetime',
        'terminated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function serverInstance(): BelongsTo
    {
        return $this->belongsTo(ServerInstance::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function serviceConfigs(): HasMany
    {
        return $this->hasMany(ServiceConfig::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(ServiceTransfer::class)->latest();
    }

    public function members(): HasMany
    {
        return $this->hasMany(ServiceMember::class)->with('user');
    }

    public function memberFor(?User $user): ?ServiceMember
    {
        if (! $user) {
            return null;
        }

        return $this->members()->where('user_id', $user->id)->first();
    }

    public function allowsMember(?User $user, string $permission): bool
    {
        if (! $user) {
            return false;
        }

        if ($this->user_id === $user->id || $user->isStaff()) {
            return true;
        }

        return $this->memberFor($user)?->allows($permission) ?? false;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
