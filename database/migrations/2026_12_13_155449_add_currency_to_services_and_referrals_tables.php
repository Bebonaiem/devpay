<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $base = strtoupper((string) config('devliopay.base_currency', 'USD'));

        // The currency the service is billed in (set from the order invoice
        // at fulfillment; renewals and upgrades invoice in this currency).
        Schema::table('services', function (Blueprint $table) use ($base) {
            $table->string('currency', 8)->default($base)->after('cycle');
        });

        // The currency a referral reward was credited in (clawback currency).
        Schema::table('referrals', function (Blueprint $table) use ($base) {
            $table->string('currency', 8)->default($base)->after('reward');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('referrals', function (Blueprint $table) {
            $table->dropColumn('currency');
        });
    }
};
