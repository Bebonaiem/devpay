<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('extensions', function (Blueprint $table) {
            $table->id();
            $table->string('type')->default('other');
            $table->string('extension');
            $table->string('name');
            $table->boolean('enabled')->default(true);
            $table->json('settings')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['type', 'extension']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extensions');
    }
};
