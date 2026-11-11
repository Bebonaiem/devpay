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
        // Drop redundant plain indexes that duplicate the foreign-key index
        // (kept for databases migrated before the cleanup).
        $this->dropIndexIfExists('ticket_attachments', 'ticket_attachments_ticket_reply_id_index');
        $this->dropIndexIfExists('service_configs', 'service_configs_service_id_index');
        $this->dropIndexIfExists('payments', 'payments_invoice_id_index');

        // Idempotency: one succeeded row per gateway transaction.
        // Nullable unique still allows multiple NULLs on MySQL/SQLite.
        try {
            Schema::table('payments', function (Blueprint $table) {
                $table->unique('txn_id', 'payments_txn_id_unique');
            });
        } catch (Throwable) {
            // Index already exists (e.g. retried migration).
        }

        // One panel server maps to at most one service.
        try {
            Schema::table('services', function (Blueprint $table) {
                $table->unique(['server_type', 'ptero_server_id'], 'services_panel_link_unique');
            });
        } catch (Throwable) {
            // Index already exists or duplicate data blocks it (fix data first).
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->dropIndexIfExists('services', 'services_panel_link_unique');
        $this->dropIndexIfExists('payments', 'payments_txn_id_unique');
    }

    protected function dropIndexIfExists(string $table, string $index): void
    {
        try {
            // SQLite throws when the index is missing; MySQL too. Swallow it.
            Schema::table($table, function (Blueprint $table) use ($index) {
                $table->dropIndex($index);
            });
        } catch (Throwable) {
            // Fallback for drivers where dropIndex needs the raw name.
            try {
                DB::statement("DROP INDEX IF EXISTS \"{$index}\"");
            } catch (Throwable) {
                // Ignore — index simply does not exist.
            }
        }
    }
};
