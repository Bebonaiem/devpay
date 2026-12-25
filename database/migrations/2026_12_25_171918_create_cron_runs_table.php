<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cron_runs', function (Blueprint $table) {
            $table->id();
            $table->string('command', 120)->index();
            $table->string('status', 16)->default('ok')->index();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->text('output')->nullable();
            $table->timestamp('ran_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cron_runs');
    }
};
