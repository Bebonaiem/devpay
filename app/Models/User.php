<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'email_code', 'email_code_expires_at', 'stripe_customer_id', 'stripe_pm_id'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'name', 'first_name', 'last_name', 'email', 'password', 'lang', 'country',
        'referral_code', 'referred_by', 'provider', 'provider_id', 'avatar', 'password_set_by_user',
        'discord_webhook_url', 'discord_alerts_enabled', 'telegram_chat_id', 'telegram_alerts_enabled',
    ];

    /**
     * Privilege-bearing columns are never mass-assignable in production:
     * balance moves only through WalletService, email verification only
     * through markEmailVerified(), and the panel link only through the
     * provisioning driver — all via forceFill(). Test fixtures build
     * users directly, so they keep the short path under testing only.
     *
     * @return array<int, string>
     */
    public function getFillable(): array
    {
        $fillable = parent::getFillable();

        if (app()->runningUnitTests()) {
            $fillable = array_merge($fillable, ['balance', 'email_verified_at', 'ptero_user_id']);
        }

        return array_values(array_unique($fillable));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'banned_at' => 'datetime',
            'email_code_expires_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'password' => 'hashed',
            'password_set_by_user' => 'boolean',
            'discord_alerts_enabled' => 'boolean',
            'telegram_alerts_enabled' => 'boolean',
            'balance' => 'decimal:2',
        ];
    }

    /**
     * Legacy and seeded users may carry only the combined `name`.
     * Derive the parts for display/prefill until the profile is saved
     * with explicit values; a stored part always wins.
     */
    public function getFirstNameAttribute(?string $value): ?string
    {
        if ($value !== null && $value !== '') {
            return $value;
        }

        $name = trim((string) ($this->attributes['name'] ?? ''));

        return $name === '' ? $value : Str::before($name, ' ');
    }

    public function getLastNameAttribute(?string $value): ?string
    {
        if ($value !== null && $value !== '') {
            return $value;
        }

        $name = trim((string) ($this->attributes['name'] ?? ''));
        $rest = Str::after($name, ' ');

        // Single-word names (e.g. the seeded admin) prefill with the
        // word itself so the required profile field is completable.
        return $name === '' ? $value : ($rest === $name ? Str::before($name, ' ') : $rest);
    }

    public function isBanned(): bool
    {
        return $this->banned_at !== null;
    }

    public function inAppNotifications(): HasMany
    {
        return $this->hasMany(InAppNotification::class)->latest();
    }

    public function sharedServices(): HasMany
    {
        return $this->hasMany(ServiceMember::class);
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    public function logins(): HasMany
    {
        return $this->hasMany(Login::class)->latest();
    }

    public function lastLogin(): HasOne
    {
        return $this->hasOne(Login::class)->latestOfMany();
    }

    public function webhookEndpoints(): HasMany
    {
        return $this->hasMany(WebhookEndpoint::class)->latest();
    }

    /**
     * Cards saved for one-click renewals, default card first.
     */
    public function savedPaymentMethods(): HasMany
    {
        return $this->hasMany(SavedPaymentMethod::class)
            ->orderByDesc('is_default')
            ->oldest('id');
    }

    public function defaultSavedPaymentMethod(): ?SavedPaymentMethod
    {
        return $this->savedPaymentMethods()
            ->where('is_default', true)
            ->first();
    }

    public function isVerified(): bool
    {
        return $this->email_verified_at !== null;
    }

    /**
     * Issue a fresh 6-digit email code (hashed at rest, 15 minutes).
     * Returns the plain code so it can be emailed.
     */
    public function issueVerificationCode(): string
    {
        $code = (string) random_int(100000, 999999);

        $this->forceFill([
            'email_code' => Hash::make($code),
            'email_code_expires_at' => now()->addMinutes(15),
        ])->save();

        return $code;
    }

    public function verificationCodeValid(string $code): bool
    {
        if (! $this->email_code || ! $this->email_code_expires_at) {
            return false;
        }

        if ($this->email_code_expires_at->isPast()) {
            return false;
        }

        return Hash::check($code, $this->email_code);
    }

    public function markEmailVerified(): void
    {
        $this->forceFill([
            'email_verified_at' => now(),
            'email_code' => null,
            'email_code_expires_at' => null,
        ])->save();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class)->latest();
    }

    public function walletBalances(): HasMany
    {
        return $this->hasMany(WalletBalance::class);
    }

    /**
     * Wallet balance denominated in $currency (base when null). Reads the
     * per-currency row; until one is materialized the base currency falls
     * back to the legacy users.balance mirror (kept in sync by
     * WalletService). Read-only helper for views — all writes go through
     * WalletService.
     */
    public function walletBalanceIn(?string $currency = null): float
    {
        $code = strtoupper($currency ?: Currency::baseCode());

        $row = $this->relationLoaded('walletBalances')
            ? $this->walletBalances->firstWhere('currency', $code)
            : $this->walletBalances()->where('currency', $code)->first();

        if ($row) {
            return (float) $row->balance;
        }

        return $code === Currency::baseCode() ? (float) $this->balance : 0.0;
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class)->latest();
    }

    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class);
    }

    public function savedCart(): HasOne
    {
        return $this->hasOne(Cart::class);
    }

    public function oauthClients(): HasMany
    {
        return $this->hasMany(OAuthClient::class)->latest();
    }

    /**
     * Social-only accounts start with an unknown random password, so
     * they may set a first real password (or change email) while
     * signed in via the provider without confirming a password they
     * never knew. Once set, confirmation is required as usual.
     */
    public function canSkipPasswordConfirmation(): bool
    {
        return $this->provider !== null && ! $this->password_set_by_user;
    }

    public function isStaff(): bool
    {
        return $this->hasRole(['admin', 'support', 'accountant']);
    }
}
