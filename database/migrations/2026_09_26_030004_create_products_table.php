<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name_ar');
            $table->string('name_en');
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            // none | pterodactyl (must match a folder in Servers/)
            $table->string('server_type', 32)->default('none');
            // Server-specific config: nest_id, egg_id, node_id, memory, cpu, disk, ...
            $table->json('settings')->nullable();
            $table->decimal('setup_fee', 12, 2)->default(0);
            $table->boolean('active')->default(true);
            $table->boolean('featured')->default(false);
            $table->integer('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
