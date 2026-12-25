<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table) {
            // Historical rows are base-currency amounts, hence the default.
            $table->string('currency', 8)
                ->default(strtoupper((string) config('devliopay.base_currency', 'USD')))
                ->after('balance_after');
        });
    }

    public function down(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->dropColumn('currency');
        });
    }
};
