<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lots are published at harga_limit now, so the markup columns go — and with
 * them the old commission basis. Commission becomes a share of the price the lot
 * actually sold for, stored per deal so a renegotiated rate cannot be restated
 * by a later config change.
 *
 * `auction_deals.max_bid_amount` stays. It used to be seeded from the auction's
 * derived ceiling; it is now the figure agreed with the buyer, which is the only
 * cap left once a percentage fee removes the arithmetic one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auction_deals', function (Blueprint $table) {
            $table->decimal('commission_rate', 6, 4)
                ->default(0.05)
                ->after('buyer_phone');
        });

        // Existing deals predate the rate, so they take the new default. Won
        // deals keep their recorded commission_amount untouched below — that
        // figure is what was actually invoiced, and recomputing it would restate
        // closed business.
        DB::table('auction_deals')->update(['commission_rate' => 0.05]);

        Schema::table('auction_deals', function (Blueprint $table) {
            if (Schema::hasColumn('auction_deals', 'markup_price_agreed')) {
                $table->dropColumn('markup_price_agreed');
            }
        });

        Schema::table('auctions', function (Blueprint $table) {
            foreach (['markup_price', 'markup_price_override'] as $column) {
                if (Schema::hasColumn('auctions', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('auctions', function (Blueprint $table) {
            $table->decimal('markup_price', 18, 0)->default(0);
            $table->decimal('markup_price_override', 18, 0)->nullable();
        });

        Schema::table('auction_deals', function (Blueprint $table) {
            $table->decimal('markup_price_agreed', 18, 0)->default(0);
            $table->dropColumn('commission_rate');
        });

        // Markup values themselves cannot be restored: they were derived from a
        // multiplier this app no longer carries.
    }
};
