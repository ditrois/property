<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a Buffer account choose which audio category its reels draw BGM from
 * (Lagu Bali / Lagu Indo / Lagu Luar). NULL means "All Categories" — pick from
 * any active track, which is the existing behaviour.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            $table->string('audio_category')->nullable()->after('watermark_text');
        });
    }

    public function down(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            $table->dropColumn('audio_category');
        });
    }
};
