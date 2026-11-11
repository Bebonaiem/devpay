<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('number', 32)->nullable()->unique()->after('id');
        });

        // Backfill existing invoices with sequential numbers per year.
        DB::table('invoices')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                $year = date('Y', strtotime($row->created_at));
                $seq = DB::table('invoices')
                    ->where('number', 'like', "INV-{$year}-%")
                    ->count() + 1;

                DB::table('invoices')->where('id', $row->id)->update([
                    'number' => sprintf('INV-%s-%04d', $year, $seq),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['number']);
            $table->dropColumn('number');
        });
    }
};
