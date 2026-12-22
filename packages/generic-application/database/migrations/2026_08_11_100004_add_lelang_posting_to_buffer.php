<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a Buffer account post auction lots instead of property listings.
 *
 * Same shape as promote_jasa_drone / promote_sosmed_kos: a flag on the account
 * plus somewhere on the post to record what was published. `auction_id` is
 * nullable and nullOnDelete — a deleted lot must not take its posting history
 * with it, which is the same reasoning that keeps `property_id` nullable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('buffer_accounts', 'promote_lelang')) {
                $table->boolean('promote_lelang')->default(false);
            }
        });

        Schema::table('buffer_posts', function (Blueprint $table) {
            if (! Schema::hasColumn('buffer_posts', 'auction_id')) {
                $table->foreignId('auction_id')
                    ->nullable()
                    ->after('property_id')
                    ->constrained('auctions')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('buffer_posts', function (Blueprint $table) {
            if (Schema::hasColumn('buffer_posts', 'auction_id')) {
                $table->dropConstrainedForeignId('auction_id');
            }
        });

        Schema::table('buffer_accounts', function (Blueprint $table) {
            if (Schema::hasColumn('buffer_accounts', 'promote_lelang')) {
                $table->dropColumn('promote_lelang');
            }
        });
    }
};
