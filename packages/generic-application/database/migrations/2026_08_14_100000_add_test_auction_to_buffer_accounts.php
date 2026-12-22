<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which auction lot the bertahap test slot is holding.
 *
 * Two things needed it. The test buttons picked a lot with AuctionSelector and
 * then forgot which one, so an operator could not choose a specific lot to try,
 * and a successful test post left no record — the next auto-post happily selected
 * the same lot again, because the selector counts BufferPost rows and none existed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            $table->foreignId('test_auction_id')
                ->nullable()
                ->after('test_property_id')
                ->constrained('auctions')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('test_auction_id');
        });
    }
};
