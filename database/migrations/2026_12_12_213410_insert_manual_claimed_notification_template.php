<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('notification_templates')->insertOrIgnore([
            'event' => 'invoice.manual_claimed',
            'name' => 'Manual payment claimed',
            'mail_enabled' => true,
            'channels_enabled' => true,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('notification_templates')->where('event', 'invoice.manual_claimed')->delete();
    }
};
