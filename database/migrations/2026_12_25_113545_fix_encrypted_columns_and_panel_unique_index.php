<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Encrypted casts store base64 ciphertext strings, not valid JSON.
        // SQLite accepts them in json columns, but MySQL/MariaDB reject them
        // with SQLSTATE[22032] Invalid JSON text.
        if (Schema::hasTable('server_instances')) {
            Schema::table('server_instances', function (Blueprint $table) {
                $table->text('settings')->nullable()->change();
            });
        }

        if (Schema::hasTable('gateway_instances')) {
            Schema::table('gateway_instances', function (Blueprint $table) {
                $table->text('settings')->nullable()->change();
            });
        }

        if (Schema::hasTable('extensions')) {
            Schema::table('extensions', function (Blueprint $table) {
                $table->text('settings')->nullable()->change();
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                $table->text('two_factor_secret')->nullable()->change();
                $table->text('two_factor_recovery_codes')->nullable()->change();
            });
        }

        // Scope panel server uniqueness by server_instance_id so two
        // separate panel instances with overlapping numeric IDs never collide.
        if (Schema::hasTable('services') && Schema::hasColumn('services', 'server_instance_id')) {
            try {
                Schema::table('services', function (Blueprint $table) {
                    $table->dropUnique('services_panel_link_unique');
                });
            } catch (Throwable) {
                try {
                    DB::statement('DROP INDEX IF EXISTS "services_panel_link_unique"');
                } catch (Throwable) {
                    // Index did not exist.
                }
            }

            try {
                Schema::table('services', function (Blueprint $table) {
                    $table->unique(['server_type', 'server_instance_id', 'ptero_server_id'], 'services_panel_link_unique');
                });
            } catch (Throwable) {
                // Index already exists or duplicate rows block creation.
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('services')) {
            try {
                Schema::table('services', function (Blueprint $table) {
                    $table->dropUnique('services_panel_link_unique');
                });
            } catch (Throwable) {
                try {
                    DB::statement('DROP INDEX IF EXISTS "services_panel_link_unique"');
                } catch (Throwable) {
                    // Ignore.
                }
            }

            try {
                Schema::table('services', function (Blueprint $table) {
                    $table->unique(['server_type', 'ptero_server_id'], 'services_panel_link_unique');
                });
            } catch (Throwable) {
                // Ignore.
            }
        }
    }
};
