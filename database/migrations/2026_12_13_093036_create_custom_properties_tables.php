<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_properties', function (Blueprint $table) {
            $table->id();
            $table->string('target')->default('product');
            $table->string('name');
            $table->string('label');
            $table->string('type')->default('text');
            $table->json('options')->nullable();
            $table->boolean('required')->default(false);
            $table->boolean('active')->default(true);
            $table->integer('sort')->default(0);
            $table->timestamps();

            $table->unique(['target', 'name']);
        });

        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custom_property_id')->constrained('custom_properties')->cascadeOnDelete();
            $table->morphs('propertyable');
            $table->text('value')->nullable();
            $table->timestamps();

            // Short explicit name: the auto-generated one exceeds MySQL's 64-char identifier limit.
            $table->unique(['custom_property_id', 'propertyable_type', 'propertyable_id'], 'properties_cp_pt_pid_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('properties');
        Schema::dropIfExists('custom_properties');
    }
};
