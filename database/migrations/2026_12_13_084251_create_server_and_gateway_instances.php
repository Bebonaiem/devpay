<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_instances', function (Blueprint $table) {
            $table->id();
            $table->string('extension');
            $table->string('name');
            $table->boolean('enabled')->default(true);
            $table->json('settings')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('gateway_instances', function (Blueprint $table) {
            $table->id();
            $table->string('extension');
            $table->string('name');
            $table->boolean('enabled')->default(true);
            $table->json('settings')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('server_instance_id')->nullable()->after('server_type')
                ->constrained('server_instances')->nullOnDelete();
        });

        Schema::table('services', function (Blueprint $table) {
            $table->foreignId('server_instance_id')->nullable()->after('server_type')
                ->constrained('server_instances')->nullOnDelete();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('gateway_instance_id')->nullable()->after('gateway')
                ->constrained('gateway_instances')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('gateway_instance_id');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropConstrainedForeignId('server_instance_id');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('server_instance_id');
        });

        Schema::dropIfExists('gateway_instances');
        Schema::dropIfExists('server_instances');
    }
};
