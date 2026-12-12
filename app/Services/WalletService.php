<?php

namespace App\Services;

use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class WalletService
{
    public function credit(User $user, float $amount, string $reason, ?Model $ref = null): WalletTransaction
    {
        abort_if($amount <= 0, 422, 'Credit amount must be positive.');

        return DB::transaction(function () use ($user, $amount, $reason, $ref) {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $balance = round((float) $locked->balance + $amount, 2);
            $locked->forceFill(['balance' => $balance])->save();

            return WalletTransaction::query()->create([
                'user_id' => $user->id,
                'amount' => round($amount, 2),
                'balance_after' => $balance,
                'reason' => $reason,
                'ref_type' => $ref?->getMorphClass(),
                'ref_id' => $ref?->getKey(),
            ]);
        });
    }

    public function debit(User $user, float $amount, string $reason, ?Model $ref = null): WalletTransaction
    {
        abort_if($amount <= 0, 422, 'Debit amount must be positive.');

        return DB::transaction(function () use ($user, $amount, $reason, $ref) {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_if((float) $locked->balance < $amount, 422, 'Insufficient wallet balance.');
            $balance = round((float) $locked->balance - $amount, 2);
            $locked->forceFill(['balance' => $balance])->save();

            return WalletTransaction::query()->create([
                'user_id' => $user->id,
                'amount' => -round($amount, 2),
                'balance_after' => $balance,
                'reason' => $reason,
                'ref_type' => $ref?->getMorphClass(),
                'ref_id' => $ref?->getKey(),
            ]);
        });
    }
}
