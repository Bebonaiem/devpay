<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->index(['status', 'expires_at']);
            $table->index(['status', 'suspended_at']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->index(['status', 'due_date']);
            $table->index(['service_id', 'type', 'status']);
            $table->index('gateway_ref');
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->index('status');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->index('status');
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->index('action');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropIndex(['status', 'expires_at']);
            $table->dropIndex(['status', 'suspended_at']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['status', 'due_date']);
            $table->dropIndex(['service_id', 'type', 'status']);
            $table->dropIndex(['gateway_ref']);
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex(['status']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['status']);
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropIndex(['action']);
        });
    }
};
