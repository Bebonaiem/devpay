<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('balance', 12, 2)->default(0)->after('password');
            $table->string('lang', 5)->default('ar')->after('balance');
            $table->string('country', 4)->nullable()->after('lang');
            $table->string('stripe_customer_id')->nullable()->after('country');
            $table->string('stripe_pm_id')->nullable()->after('stripe_customer_id');
            $table->string('referral_code', 16)->nullable()->unique()->after('stripe_pm_id');
            $table->foreignId('referred_by')->nullable()->after('referral_code')
                ->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('ptero_user_id')->nullable()->after('referred_by');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referred_by');
            $table->dropColumn([
                'balance', 'lang', 'country', 'stripe_customer_id',
                'stripe_pm_id', 'referral_code', 'ptero_user_id',
            ]);
        });
    }
};
