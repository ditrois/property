<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-account overlay text for the auto-post reel:
 *   whatsapp_number  rendered under the price in the centre block
 *   watermark_text   rendered small at the very top and very bottom of the video
 *
 * Both nullable — older accounts work without them; the overlay just skips
 * those lines when empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            $table->string('whatsapp_number')->nullable()->after('channel_ids');
            $table->string('watermark_text')->nullable()->after('whatsapp_number');
        });
    }

    public function down(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_number', 'watermark_text']);
        });
    }
};
