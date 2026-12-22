<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audio tracks are now grouped into three fixed categories (Lagu Bali, Lagu
 * Indo, Lagu Luar) so a Buffer account can pick which pool its reels draw BGM
 * from. The default backfills every existing row to "Lagu Bali".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audios', function (Blueprint $table) {
            $table->string('category')->default('Lagu Bali')->after('name');
            $table->index('category');
        });
    }

    public function down(): void
    {
        Schema::table('audios', function (Blueprint $table) {
            $table->dropIndex(['category']);
            $table->dropColumn('category');
        });
    }
};
