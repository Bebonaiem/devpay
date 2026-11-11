<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->index(['user_id', 'status']);
            $table->index(['status', 'paid_at']);
            $table->index(['type', 'status']);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->index(['user_id', 'status']);
            $table->index(['server_type', 'ptero_server_id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->index('user_id');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->index('invoice_id');
            $table->index('txn_id');
        });

        Schema::table('product_prices', function (Blueprint $table) {
            $table->index(['product_id', 'cycle']);
        });

        Schema::table('coupons', function (Blueprint $table) {
            $table->index('code');
        });

        Schema::table('carts', function (Blueprint $table) {
            $table->index('user_id');
        });

        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'status']);
            $table->dropIndex(['status', 'paid_at']);
            $table->dropIndex(['type', 'status']);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'status']);
            $table->dropIndex(['server_type', 'ptero_server_id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['invoice_id']);
            $table->dropIndex(['txn_id']);
        });

        Schema::table('product_prices', function (Blueprint $table) {
            $table->dropIndex(['product_id', 'cycle']);
        });

        Schema::table('coupons', function (Blueprint $table) {
            $table->dropIndex(['code']);
        });

        Schema::table('carts', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
        });

        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'created_at']);
        });
    }
};
