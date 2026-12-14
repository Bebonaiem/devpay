<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_transfers', function (Blueprint $table) {
            // Null when the offer was sent to an email that had no
            // account yet; filled in when that person accepts.
            $table->foreignId('to_user_id')->nullable()->change();
            $table->string('to_email')->nullable()->after('to_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('service_transfers', function (Blueprint $table) {
            $table->dropColumn('to_email');
            $table->foreignId('to_user_id')->nullable(false)->change();
        });
    }
};
