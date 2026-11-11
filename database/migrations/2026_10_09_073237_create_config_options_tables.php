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
        Schema::create('config_options', function (Blueprint $table) {
            $table->id();
            $table->json('name');
            $table->json('description')->nullable();
            // select: pick one of values[].{key,label,price,setup}
            // number: qty * price (+setup once); checkbox: flat price when checked
            $table->string('type', 16)->default('select');
            $table->json('values')->nullable();
            $table->boolean('required')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('config_option_product', function (Blueprint $table) {
            $table->foreignId('config_option_id')->constrained('config_options')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->primary(['config_option_id', 'product_id']);
        });

        Schema::create('service_configs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->foreignId('config_option_id')->constrained('config_options')->cascadeOnDelete();
            $table->string('label');
            $table->string('value');
            $table->decimal('price', 12, 2)->default(0);
            $table->decimal('setup_fee', 12, 2)->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_configs');
        Schema::dropIfExists('config_option_product');
        Schema::dropIfExists('config_options');
    }
};
