<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * invoices.service_id could not be a foreign key in the original create
     * migration (services is created two migrations later, and MySQL/MariaDB
     * reject forward FKs). Add it now that both tables exist. SQLite cannot
     * add FKs via ALTER and already has the inline FK on existing installs,
     * so this only applies to MySQL-family drivers.
     */
    public function up(): void
    {
        if (! Schema::hasTable('invoices') || ! Schema::hasTable('services') || ! Schema::hasColumn('invoices', 'service_id')) {
            return;
        }

        if (Schema::getConnection()->getDriverName() !== 'mysql' || $this->constraintExists()) {
            return;
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreign('service_id')->references('id')->on('services')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql' || ! Schema::hasTable('invoices') || ! $this->constraintExists()) {
            return;
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['service_id']);
        });
    }

    protected function constraintExists(): bool
    {
        return DB::table('information_schema.REFERENTIAL_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::connection()->getDatabaseName())
            ->where('CONSTRAINT_NAME', 'invoices_service_id_foreign')
            ->exists();
    }
};
