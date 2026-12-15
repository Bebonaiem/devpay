<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            // services is created later (030011): MySQL/MariaDB reject FKs to
            // not-yet-existing tables (SQLite tolerates them). The FK is added
            // by a later migration once services exists.
            if (Schema::hasTable('services')) {
                $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            } else {
                $table->unsignedBigInteger('service_id')->nullable()->index();
            }
            // order | renewal | upgrade | wallet
            $table->string('type', 16)->default('order');
            // pending | paid | overdue | cancelled | refunded
            $table->string('status', 16)->default('pending');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('setup_fee', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('tax', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->string('currency', 8)->default('USD');
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('gateway', 32)->nullable();
            $table->string('gateway_ref')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
