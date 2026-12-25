<?php

namespace App\Models;

use Database\Factories\SavedPaymentMethodFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Hidden(['gateway_pm_id'])]
class SavedPaymentMethod extends Model
{
    /** @use HasFactory<SavedPaymentMethodFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'gateway',
        'gateway_pm_id',
        'brand',
        'last4',
        'exp_month',
        'exp_year',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'exp_month' => 'integer',
            'exp_year' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Human label for lists, e.g. "Visa •••• 4242". Brand/last4 are
     * display-only details captured when the card was saved; legacy
     * backfilled rows may not have them.
     */
    public function brandLabel(): string
    {
        $names = [
            'visa' => 'Visa',
            'mastercard' => 'Mastercard',
            'amex' => 'Amex',
            'discover' => 'Discover',
            'diners' => 'Diners Club',
            'jcb' => 'JCB',
            'unionpay' => 'UnionPay',
        ];

        $key = strtolower(trim((string) $this->brand));
        $brand = $names[$key] ?? ($this->brand ? Str::title((string) $this->brand) : __('Card'));

        return $brand.($this->last4 ? ' •••• '.$this->last4 : '');
    }

    public function expiryLabel(): ?string
    {
        if (! $this->exp_month || ! $this->exp_year) {
            return null;
        }

        return sprintf('%02d/%d', $this->exp_month, $this->exp_year);
    }

    /**
     * Make this card the user's auto-renewal card: unset any other
     * default, then mirror the choice onto the legacy users columns
     * that gateway charging still reads.
     */
    public function markAsDefault(): void
    {
        DB::transaction(function () {
            $this->user->savedPaymentMethods()
                ->whereKeyNot($this->getKey())
                ->update(['is_default' => false]);

            $this->forceFill(['is_default' => true])->save();

            self::syncLegacyColumns($this->user);
        });
    }

    /**
     * Mirror the current default card onto users.stripe_pm_id (null
     * when no card remains) so existing single-card code paths keep
     * working unchanged.
     */
    public static function syncLegacyColumns(User $user): void
    {
        $default = $user->savedPaymentMethods()
            ->where('is_default', true)
            ->first();

        $user->forceFill(['stripe_pm_id' => $default?->gateway_pm_id])->save();
    }
}
