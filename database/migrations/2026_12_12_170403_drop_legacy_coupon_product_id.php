<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Coupons gained a many-to-many products pivot (coupon_product) for
     * multi-product scope, superseding the legacy single product_id
     * column. Copy any legacy values into the pivot, then drop the column.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('coupons', 'product_id')) {
            return;
        }

        DB::table('coupons')
            ->whereNotNull('product_id')
            ->orderBy('id')
            ->chunkById(200, function ($coupons) {
                foreach ($coupons as $coupon) {
                    DB::table('coupon_product')->insertOrIgnore([
                        'coupon_id' => $coupon->id,
                        'product_id' => $coupon->product_id,
                    ]);
                }
            });

        Schema::table('coupons', function (Blueprint $table) {
            $table->dropForeign(['product_id']);
            $table->dropColumn('product_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('coupons', 'product_id')) {
            return;
        }

        Schema::table('coupons', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->after('scope')->constrained()->nullOnDelete();
        });

        // Restore the first covered product per coupon as the legacy value.
        $firstPerCoupon = DB::table('coupon_product')
            ->select('coupon_id', DB::raw('MIN(product_id) as product_id'))
            ->groupBy('coupon_id')
            ->get();

        foreach ($firstPerCoupon as $row) {
            DB::table('coupons')->where('id', $row->coupon_id)->update(['product_id' => $row->product_id]);
        }
    }
};
