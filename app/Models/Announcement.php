<?php

namespace App\Models;

use App\Support\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Announcement extends Model
{
    /** Who can see the announcement: everyone, signed-in clients, or staff (admin dashboard). */
    public const AUDIENCES = ['all', 'clients', 'staff'];

    protected $fillable = [
        'title', 'body',
        'type', 'audience', 'active', 'starts_at', 'ends_at',
    ];

    protected $casts = [
        'title' => 'array',
        'body' => 'array',
        'active' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function scopeVisible(Builder $query): Builder
    {
        $now = now();

        return $query->where('active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->latest();
    }

    /** Users who dismissed this announcement (per-user banner state). */
    public function dismissedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'announcement_user')->withTimestamps();
    }

    public function title(?string $locale = null): string
    {
        return (string) (Locales::pick($this->title, $locale) ?? '');
    }

    public function body(?string $locale = null): ?string
    {
        return Locales::pick($this->body, $locale);
    }
}
