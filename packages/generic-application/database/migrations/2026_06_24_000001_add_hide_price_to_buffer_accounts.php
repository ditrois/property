<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-account "sembunyikan harga" toggle for Buffer auto-posting (issue #407).
 *
 * When hide_price is on, the property price is omitted from BOTH the caption
 * and the video overlay. The caption instead carries a call-to-action asking
 * viewers to comment "info" to get the details/price — a common engagement
 * tactic on IG / TikTok / FB (comments boost the post in the feed algorithm
 * and open a DM thread the operator can answer privately).
 *
 * Guarded with hasColumn so the migration is safe to re-run (CI parity).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('buffer_accounts', 'hide_price')) {
                $table->boolean('hide_price')->default(false)->after('watermark_text');
            }
        });
    }

    public function down(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            if (Schema::hasColumn('buffer_accounts', 'hide_price')) {
                $table->dropColumn('hide_price');
            }
        });
    }
};
