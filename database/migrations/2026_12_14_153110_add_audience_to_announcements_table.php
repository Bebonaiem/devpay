<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            // all = everyone (incl. guests), clients = signed-in customers,
            // staff = admin dashboard only. Existing rows stay 'all'.
            $table->string('audience', 16)->default('all')->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropColumn('audience');
        });
    }
};
