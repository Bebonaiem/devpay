<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/**
 * A machine/API client owned by a user (Paymenter-style OAuth client).
 * Authentication uses Sanctum personal access tokens where this model
 * is the tokenable: the client secret is the Sanctum plain-text token,
 * hashed at rest by Sanctum and shown exactly once at creation.
 */
class OAuthClient extends Model
{
    use HasApiTokens;

    // Explicit: the inferred plural of OAuthClient would be "o_auth_clients".
    protected $table = 'oauth_clients';

    /** Abilities a client token may be granted. */
    public const ABILITIES = ['invoices:read', 'services:read', 'services:reinstall'];

    protected $fillable = ['user_id', 'name', 'client_id', 'abilities', 'expires_at'];

    protected $casts = [
        'abilities' => 'array',
        'expires_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (OAuthClient $client) {
            $client->client_id ??= (string) Str::uuid();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
