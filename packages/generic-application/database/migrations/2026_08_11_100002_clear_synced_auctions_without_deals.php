<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Clears the synced inventory so lots are re-entered by hand from a clean slate.
 *
 * Deliberately NOT a truncate. `auction_deals.auction_id` is cascadeOnDelete, so
 * emptying `auctions` would take every AuctionDeal with it — won deals, their
 * fees, and the commission figures the Joki Lelang stats are built from. Rows
 * that carry a deal are therefore kept: they are the ones with real money
 * attached, and an admin can archive them by hand if they are stale.
 *
 * Force-deletes rather than soft-deletes; a soft-deleted row would keep holding
 * its unique slug and external_id against a re-entered lot.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('auctions')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('auction_deals')
                    ->whereColumn('auction_deals.auction_id', 'auctions.id');
            })
            ->delete();
    }

    public function down(): void
    {
        // Irreversible: the deleted rows came from an upstream feed that no
        // longer has a client in this app.
    }
};
