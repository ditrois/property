<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Produk Lain" (Other Products) support for Buffer accounts.
 *
 * Two promo sub-businesses (issues #358 / #359) can be turned on per account:
 *   - promote_jasa_pengukuran  → "Jasa Pengukuran Ulang Tanah"
 *   - promote_patok_bpn        → "Jual Patok Tanah BPN"
 *
 * test_product_kind discriminates which product the shared bertahap test slot
 * (test_status / test_video_s3_key / test_caption …) currently holds, so the
 * matching "Post ke Buffer" button knows whether the ready video is a property
 * reel (null), or one of the other-product reels. null = property / Seratus.
 *
 * Guarded with hasColumn so the migration is safe to re-run (CI parity).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('buffer_accounts', 'promote_jasa_pengukuran')) {
                $table->boolean('promote_jasa_pengukuran')->default(false)->after('audio_category');
            }
            if (! Schema::hasColumn('buffer_accounts', 'promote_patok_bpn')) {
                $table->boolean('promote_patok_bpn')->default(false)->after('promote_jasa_pengukuran');
            }
            if (! Schema::hasColumn('buffer_accounts', 'test_product_kind')) {
                $table->string('test_product_kind')->nullable()->after('test_property_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            foreach (['promote_jasa_pengukuran', 'promote_patok_bpn', 'test_product_kind'] as $column) {
                if (Schema::hasColumn('buffer_accounts', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
