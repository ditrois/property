<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-platform "wajib" flag — when true, the post-create form requires a link
 * for that platform; when false, the link is optional (operator can skip it
 * if the platform isn't relevant for that property).
 *
 * Default true so existing platforms keep their current mandatory behaviour
 * after the migration — admins explicitly opt platforms out by toggling it off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_media', function (Blueprint $table) {
            $table->boolean('wajib')->default(true)->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('social_media', function (Blueprint $table) {
            $table->dropColumn('wajib');
        });
    }
};
