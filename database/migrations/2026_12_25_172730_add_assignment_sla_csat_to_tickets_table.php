<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            if (! Schema::hasColumn('tickets', 'first_staff_reply_at')) {
                $table->timestamp('first_staff_reply_at')->nullable()->after('status');
            }
            if (! Schema::hasColumn('tickets', 'closed_at')) {
                $table->timestamp('closed_at')->nullable()->after('first_staff_reply_at');
            }
            if (! Schema::hasColumn('tickets', 'csat_rating')) {
                $table->unsignedTinyInteger('csat_rating')->nullable()->after('closed_at');
            }
            if (! Schema::hasColumn('tickets', 'csat_comment')) {
                $table->string('csat_comment', 500)->nullable()->after('csat_rating');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn(['first_staff_reply_at', 'closed_at', 'csat_rating', 'csat_comment']);
        });
    }
};
