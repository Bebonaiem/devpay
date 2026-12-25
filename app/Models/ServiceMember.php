<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceMember extends Model
{
    /** @var array<int, string> */
    public const PERMISSIONS = ['view', 'power', 'reinstall', 'rename'];

    protected $fillable = ['service_id', 'user_id', 'permissions'];

    protected $casts = [
        'permissions' => 'array',
    ];

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function allows(string $permission): bool
    {
        return in_array($permission, (array) ($this->permissions ?? []), true);
    }
}
