<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The facts a buyer asks about that lelang.go.id never sends — issue #1054.
 *
 * Named after their `properties` equivalents on purpose, so the two listing
 * types read alike to whoever is filling them in. `photo_bidang` is the one
 * with no equivalent: the Sentuh Tanahku parcel screenshot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auctions', function (Blueprint $table) {
            $table->string('titik_koordinat')->nullable()->after('alamat');
            $table->string('link_gmaps')->nullable()->after('titik_koordinat');
            $table->string('zona')->nullable()->after('link_gmaps');
            $table->decimal('lebar_jalan', 5, 2)->nullable()->after('zona');
            $table->string('akses_jalan')->nullable()->after('lebar_jalan');

            // A string, unlike properties.hadap_ke: a lot can face two
            // directions at once, or be a hook, and a compass select cannot say
            // that.
            $table->string('hadap_ke')->nullable()->after('akses_jalan');

            $table->json('photo_bidang')->nullable()->after('hadap_ke');

            // Item keys an Admin marked not applicable. The sync pulls every
            // Bali lot, vehicles and machinery included, and "zona" means
            // nothing for those — without this they would sit in the task queue
            // forever and hold the nav badge above zero.
            $table->json('detail_tidak_tersedia')->nullable()->after('photo_bidang');

            // Derived from LotDetailChecklist in Auction's saving hook, so the
            // rule lives in PHP rather than being written a second time in SQL:
            // testing json array membership is JSON_CONTAINS on production MySQL
            // and json_each on the SQLite the tests run against.
            //
            // Maintained by model events only — never mass-update a research
            // column through the query builder.
            //
            // `true` is the correct backfill without a data migration: at this
            // moment no lot has any of these columns filled.
            $table->boolean('detail_incomplete')->default(true)->index()->after('detail_tidak_tersedia');
        });
    }

    public function down(): void
    {
        Schema::table('auctions', function (Blueprint $table) {
            $table->dropIndex(['detail_incomplete']);
            $table->dropColumn([
                'titik_koordinat',
                'link_gmaps',
                'zona',
                'lebar_jalan',
                'akses_jalan',
                'hadap_ke',
                'photo_bidang',
                'detail_tidak_tersedia',
                'detail_incomplete',
            ]);
        });
    }
};
