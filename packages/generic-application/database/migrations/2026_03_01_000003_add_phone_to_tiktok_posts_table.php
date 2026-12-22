<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('tiktok_posts', 'phone')) {
            return;
        }

        Schema::table('tiktok_posts', function (Blueprint $table) {
            $table->string('phone')->nullable()->after('property_id');
        });
    }

    public function down(): void
    {
        Schema::table('tiktok_posts', function (Blueprint $table) {
            $table->dropColumn('phone');
        });
    }
};
