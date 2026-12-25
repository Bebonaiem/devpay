<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('banned_at')->nullable()->after('email_verified_at');
            $table->string('ban_reason', 500)->nullable()->after('banned_at');
            $table->string('discord_webhook_url', 2000)->nullable()->after('ban_reason');
            $table->boolean('discord_alerts_enabled')->default(false)->after('discord_webhook_url');
            $table->string('telegram_chat_id', 64)->nullable()->after('discord_alerts_enabled');
            $table->boolean('telegram_alerts_enabled')->default(false)->after('telegram_chat_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'banned_at',
                'ban_reason',
                'discord_webhook_url',
                'discord_alerts_enabled',
                'telegram_chat_id',
                'telegram_alerts_enabled',
            ]);
        });
    }
};
