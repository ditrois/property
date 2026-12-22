<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Buffer accounts named "Seratus Art" post from public/seratus_products.json
 * instead of from Property rows. Those posts have no property_id, so:
 *   - property_id becomes nullable
 *   - seratus_product_kode records which JSON product was posted, so the
 *     selector can enforce a per-account "once every 2 weeks" cooldown.
 *
 * NOTE on the explicit index name: MySQL caps identifier names at 64 chars and
 * Laravel's auto-generated name
 * (buffer_posts_buffer_account_id_seratus_product_kode_posted_at_index, 66) is
 * over the limit, so we name it by hand. The column add is guarded with
 * hasColumn() so this migration is safe to re-run after a deploy that failed at
 * the index step *after* the column had already been committed (MySQL DDL is
 * auto-committed per statement).
 */
return new class extends Migration
{
    private const COOLDOWN_INDEX = 'buffer_posts_seratus_cooldown_idx';

    public function up(): void
    {
        Schema::table('buffer_posts', function (Blueprint $table) {
            $table->foreignId('property_id')->nullable()->change();

            if (! Schema::hasColumn('buffer_posts', 'seratus_product_kode')) {
                $table->string('seratus_product_kode')->nullable()->after('property_id');
            }

            $table->index(
                ['buffer_account_id', 'seratus_product_kode', 'posted_at'],
                self::COOLDOWN_INDEX,
            );
        });
    }

    public function down(): void
    {
        Schema::table('buffer_posts', function (Blueprint $table) {
            $table->dropIndex(self::COOLDOWN_INDEX);
            $table->dropColumn('seratus_product_kode');
            $table->foreignId('property_id')->nullable(false)->change();
        });
    }
};
