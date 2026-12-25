<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('currency', 8);
            $table->decimal('balance', 16, 3)->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'currency']);
        });

        // Backfill: every existing balance was base-currency money held in
        // users.balance; seed the base-currency wallet row from it so the
        // per-currency table starts out identical to the legacy column.
        $base = strtoupper((string) config('devliopay.base_currency', 'USD'));

        DB::table('users')->where('balance', '!=', 0)->orderBy('id')->chunkById(500, function ($users) use ($base) {
            foreach ($users as $user) {
                DB::table('wallet_balances')->insertOrIgnore([
                    'user_id' => $user->id,
                    'currency' => $base,
                    'balance' => $user->balance,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_balances');
    }
};
