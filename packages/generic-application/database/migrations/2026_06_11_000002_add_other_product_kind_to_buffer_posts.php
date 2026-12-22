<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Produk Lain" promo reels (Jasa Pengukuran Ulang Tanah / Jual Patok Tanah
 * BPN) are posted weekly with no Property and no Seratus product behind them,
 * so we record which product was posted in other_product_kind. The weekly
 * command uses (buffer_account_id, other_product_kind, posted_at) to enforce a
 * "once a week per product" cadence, hence the explicit composite index.
 *
 * Index name is set by hand (MySQL caps identifiers at 64 chars) and both the
 * column add and the index add are guarded so the migration is safe to re-run
 * after a partially-applied deploy.
 */
return new class extends Migration
{
    private const COOLDOWN_INDEX = 'buffer_posts_other_product_cooldown_idx';

    public function up(): void
    {
        Schema::table('buffer_posts', function (Blueprint $table) {
            if (! Schema::hasColumn('buffer_posts', 'other_product_kind')) {
                $table->string('other_product_kind')->nullable()->after('seratus_product_kode');
            }
        });

        if (! $this->indexExists(self::COOLDOWN_INDEX)) {
            Schema::table('buffer_posts', function (Blueprint $table) {
                $table->index(
                    ['buffer_account_id', 'other_product_kind', 'posted_at'],
                    self::COOLDOWN_INDEX,
                );
            });
        }
    }

    public function down(): void
    {
        Schema::table('buffer_posts', function (Blueprint $table) {
            if ($this->indexExists(self::COOLDOWN_INDEX)) {
                $table->dropIndex(self::COOLDOWN_INDEX);
            }
            if (Schema::hasColumn('buffer_posts', 'other_product_kind')) {
                $table->dropColumn('other_product_kind');
            }
        });
    }

    /**
     * Driver-agnostic index existence check (SQLite in CI, MySQL in prod).
     */
    private function indexExists(string $name): bool
    {
        try {
            $indexes = Schema::getIndexes('buffer_posts');
        } catch (\Throwable) {
            return false;
        }
        foreach ($indexes as $index) {
            if (($index['name'] ?? null) === $name) {
                return true;
            }
        }
        return false;
    }
};
