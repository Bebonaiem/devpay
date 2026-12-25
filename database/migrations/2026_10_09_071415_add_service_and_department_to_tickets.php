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
        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('service_id')->nullable()->after('assigned_to')->constrained('services')->nullOnDelete();
            $table->string('department', 64)->nullable()->after('service_id');
            $table->index(['status', 'department']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex(['status', 'department']);
            $table->dropConstrainedForeignId('service_id');
            $table->dropColumn('department');
        });
    }
};
