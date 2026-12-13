<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->json('properties')->nullable();
            $table->string('bill_to')->nullable();
            $table->string('tax_name')->nullable();
            $table->decimal('tax_rate', 8, 2)->nullable();
            $table->string('tax_country', 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_snapshots');
    }
};
