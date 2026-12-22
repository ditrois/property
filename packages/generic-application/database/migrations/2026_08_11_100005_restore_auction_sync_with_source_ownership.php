<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brings the lelang.go.id sync back alongside hand-entered lots.
 *
 * `source` is what makes the two coexist. The sync owns rows it created and
 * never touches anything else — without it, every hand-entered lot looks
 * "absent from upstream" on each run and gets ended, which is what made the
 * sync unsafe to keep once CRUD existed.
 *
 * Backfill: a non-null `external_id` can only have come from the old sync,
 * because hand-entered lots default to none. Those rows go back under sync
 * ownership; everything else is marked manual and is now permanently safe.
 */
return new class extends Migration
{
    public const SOURCE_UPSTREAM = 'lelang.go.id';

    public const SOURCE_MANUAL = 'manual';

    public function up(): void
    {
        Schema::table('auctions', function (Blueprint $table) {
            if (! Schema::hasColumn('auctions', 'source')) {
                $table->string('source')->default(self::SOURCE_MANUAL)->index();
            }
            // Both were dropped with the sync and are needed again: the raw
            // payload for debugging an upstream shape change, the timestamp to
            // show when a lot last heard from upstream.
            if (! Schema::hasColumn('auctions', 'source_payload')) {
                $table->json('source_payload')->nullable();
            }
            if (! Schema::hasColumn('auctions', 'last_synced_at')) {
                $table->timestamp('last_synced_at')->nullable();
            }
        });

        DB::table('auctions')
            ->whereNotNull('external_id')
            ->update(['source' => self::SOURCE_UPSTREAM]);

        if (! Schema::hasTable('auction_sync_logs')) {
            Schema::create('auction_sync_logs', function (Blueprint $table) {
                $table->id();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->unsignedInteger('pages_fetched')->default(0);
                $table->unsignedInteger('items_created')->default(0);
                $table->unsignedInteger('items_updated')->default(0);
                $table->unsignedInteger('items_ended')->default(0);
                // Lots upstream returned that this app will not overwrite
                // because an admin has taken them over.
                $table->unsignedInteger('items_skipped_detached')->default(0);
                $table->json('errors')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('auction_sync_logs');

        Schema::table('auctions', function (Blueprint $table) {
            foreach (['source', 'source_payload', 'last_synced_at'] as $column) {
                if (Schema::hasColumn('auctions', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
