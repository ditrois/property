<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tiktok_posts')) {
            return;
        }

        Schema::table('tiktok_posts', function (Blueprint $table) {
            $table->unsignedBigInteger('tiktok_account_id')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('tiktok_posts', function (Blueprint $table) {
            $table->unsignedBigInteger('tiktok_account_id')->nullable(false)->change();
        });
    }
};
