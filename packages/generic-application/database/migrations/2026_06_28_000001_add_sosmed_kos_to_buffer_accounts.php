<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Sosmed Kos" support for Buffer accounts.
 *
 * A third "Produk Lain" promo kind that, unlike Jasa Pengukuran / Patok BPN,
 * sources its photos from operator-pasted JSON (the foto-kost-gianyar.json
 * format: { "kos": [ { "name": ..., "images": ["https://…", …] } ] }) instead
 * of from Property rows or bundled files:
 *
 *   - promote_sosmed_kos → toggle the weekly auto-post for kos reels.
 *   - sosmed_kos_json     → the pasted JSON payload (public image URLs).
 *
 * The promo kind itself is recorded in the shared buffer_accounts.test_product_kind
 * / buffer_posts.other_product_kind columns added by the earlier Produk Lain
 * migration — no new columns needed there, and the existing weekly-cooldown
 * index already covers the new kind.
 *
 * Guarded with hasColumn so the migration is safe to re-run (CI parity).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('buffer_accounts', 'promote_sosmed_kos')) {
                $table->boolean('promote_sosmed_kos')->default(false)->after('promote_patok_bpn');
            }
            if (! Schema::hasColumn('buffer_accounts', 'sosmed_kos_json')) {
                $table->longText('sosmed_kos_json')->nullable()->after('promote_sosmed_kos');
            }
        });
    }

    public function down(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            foreach (['promote_sosmed_kos', 'sosmed_kos_json'] as $column) {
                if (Schema::hasColumn('buffer_accounts', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
