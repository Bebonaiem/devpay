<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\User;
use App\Models\WalletBalance;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Per-currency wallet ledger. Each (user, currency) pair has its own
 * balance row in wallet_balances; users.balance is kept as a mirror of
 * the BASE currency row for legacy readers. All amounts passed in are
 * already denominated in $currency — no conversion happens here.
 */
class WalletService
{
    /** Balance in $currency (base currency when null). */
    public function balance(User $user, ?string $currency = null): float
    {
        return $user->walletBalanceIn($currency);
    }

    /**
     * Every currency balance worth showing: non-zero rows plus the base
     * currency (which always has the users.balance mirror as fallback).
     *
     * @return array<string, float>
     */
    public function balances(User $user): array
    {
        $base = Currency::baseCode();
        $out = [$base => $user->walletBalanceIn($base)];

        $rows = $user->relationLoaded('walletBalances')
            ? $user->walletBalances->filter(fn ($r) => (float) $r->balance !== 0.0)->sortBy('currency')
            : $user->walletBalances()->where('balance', '!=', 0)->orderBy('currency')->get();

        foreach ($rows as $row) {
            $out[strtoupper((string) $row->currency)] = (float) $row->balance;
        }

        return $out;
    }

    public function credit(User $user, float $amount, string $reason, ?Model $ref = null, ?string $currency = null): WalletTransaction
    {
        abort_if($amount <= 0, 422, 'Credit amount must be positive.');

        return $this->apply($user, $amount, $reason, $ref, $currency);
    }

    public function debit(User $user, float $amount, string $reason, ?Model $ref = null, ?string $currency = null): WalletTransaction
    {
        abort_if($amount <= 0, 422, 'Debit amount must be positive.');

        return $this->apply($user, -$amount, $reason, $ref, $currency);
    }

    protected function apply(User $user, float $signedAmount, string $reason, ?Model $ref, ?string $currency): WalletTransaction
    {
        $code = strtoupper($currency ?: Currency::baseCode());
        $exponent = Currency::exponent($code);
        $amount = round($signedAmount, $exponent);
        $base = Currency::baseCode();

        return DB::transaction(function () use ($user, $amount, $reason, $ref, $code, $exponent, $base) {
            // Locking the user row serializes wallet writes per user, so
            // materializing the balance row below cannot race itself.
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $row = WalletBalance::query()
                ->where('user_id', $locked->id)
                ->where('currency', $code)
                ->lockForUpdate()
                ->first();

            if (! $row) {
                $row = WalletBalance::query()->create([
                    'user_id' => $locked->id,
                    'currency' => $code,
                    // First touch of the base wallet inherits the legacy
                    // users.balance amount; other currencies start at 0.
                    'balance' => $code === $base ? (float) $locked->balance : 0,
                ]);
            }

            $current = (float) $row->balance;
            abort_if($amount < 0 && $current < abs($amount), 422, 'Insufficient wallet balance.');

            $balance = round($current + $amount, $exponent);
            $row->forceFill(['balance' => $balance])->save();

            if ($code === $base) {
                $locked->forceFill(['balance' => $balance])->save();
            }

            return WalletTransaction::query()->create([
                'user_id' => $user->id,
                'amount' => $amount,
                'balance_after' => $balance,
                'currency' => $code,
                'reason' => $reason,
                'ref_type' => $ref?->getMorphClass(),
                'ref_id' => $ref?->getKey(),
            ]);
        });
    }
}
