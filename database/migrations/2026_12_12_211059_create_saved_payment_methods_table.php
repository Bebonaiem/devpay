<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('saved_payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('gateway')->default('stripe');
            $table->string('gateway_pm_id');
            $table->string('brand')->nullable();
            $table->char('last4', 4)->nullable();
            $table->unsignedTinyInteger('exp_month')->nullable();
            $table->unsignedSmallInteger('exp_year')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'gateway_pm_id']);
            $table->index(['user_id', 'is_default']);
        });

        // Backfill: users who saved a card under the single-card scheme
        // (users.stripe_pm_id) get that card as their default row. The
        // legacy columns stay as a mirror of the default card.
        DB::table('users')
            ->whereNotNull('stripe_pm_id')
            ->where('stripe_pm_id', '!=', '')
            ->orderBy('id')
            ->each(function ($user) {
                DB::table('saved_payment_methods')->insert([
                    'user_id' => $user->id,
                    'gateway' => 'stripe',
                    'gateway_pm_id' => $user->stripe_pm_id,
                    'is_default' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('saved_payment_methods');
    }
};
