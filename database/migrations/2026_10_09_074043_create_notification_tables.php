<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->string('event', 64)->unique();
            $table->string('name');
            $table->string('subject', 500)->nullable();
            $table->text('body')->nullable();
            $table->boolean('mail_enabled')->default(true);
            $table->boolean('channels_enabled')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('event', 64);
            $table->boolean('mail_enabled')->default(true);
            $table->boolean('channels_enabled')->default(true);
            $table->timestamps();
            $table->unique(['user_id', 'event']);
        });

        $events = [
            'invoice.created' => 'Invoice ready',
            'invoice.paid' => 'Payment received',
            'invoice.overdue' => 'Invoice overdue',
            'invoice.payment_failed' => 'Payment failed',
            'service.suspended' => 'Service suspended',
            'service.expiring' => 'Service expiring',
            'service.terminated' => 'Service terminated',
            'order.provisioned' => 'Order provisioned',
            'ticket.created' => 'Ticket received',
            'ticket.reply' => 'Ticket reply',
            'cancellation.requested' => 'Cancellation requested',
            'cancellation.decided' => 'Cancellation decided',
            'cart.abandoned' => 'Abandoned cart',
            'user.welcome' => 'Welcome',
            'user.verify' => 'Verification code',
            'wallet.credited' => 'Wallet credited',
            'referral.earned' => 'Referral earned',
        ];

        foreach ($events as $event => $name) {
            DB::table('notification_templates')->insert([
                'event' => $event,
                'name' => $name,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notification_templates');
    }
};
