<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Auctions are hand-entered now, so the columns that only ever carried upstream
 * data go, and `external_id` stops being required.
 *
 * The unique index on `external_id` stays. Both MySQL and SQLite permit
 * repeated NULLs in a unique index, so hand-entered lots simply carry none
 * while any historical upstream ids keep their guarantee.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auctions', function (Blueprint $table) {
            $table->string('external_id')->nullable()->change();
        });

        Schema::table('auctions', function (Blueprint $table) {
            foreach (['source_payload', 'last_synced_at'] as $column) {
                if (Schema::hasColumn('auctions', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::dropIfExists('auction_sync_logs');
    }

    public function down(): void
    {
        Schema::table('auctions', function (Blueprint $table) {
            $table->json('source_payload')->nullable();
            $table->timestamp('last_synced_at')->nullable();
        });

        // Deliberately not restored: re-requiring external_id would fail against
        // any hand-entered row, and rolling back cannot invent upstream ids.
    }
};
