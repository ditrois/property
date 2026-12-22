<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Produk Lain" promo reels are now spread across the week at a random day +
 * time (>= 4h apart per account) instead of all firing at the Monday 08:00
 * run. The weekly command pre-creates a pending BufferPost with scheduled_at
 * and dispatches the post job with a matching delay, so the planned post time
 * is observable in the table (mirrors buffer_post_slots / scheduled XPosts).
 *
 * Guarded so the migration is safe to re-run after a partially-applied deploy.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_posts', function (Blueprint $table) {
            if (! Schema::hasColumn('buffer_posts', 'scheduled_at')) {
                $table->timestamp('scheduled_at')->nullable()->after('other_product_kind');
            }
        });
    }

    public function down(): void
    {
        Schema::table('buffer_posts', function (Blueprint $table) {
            if (Schema::hasColumn('buffer_posts', 'scheduled_at')) {
                $table->dropColumn('scheduled_at');
            }
        });
    }
};
