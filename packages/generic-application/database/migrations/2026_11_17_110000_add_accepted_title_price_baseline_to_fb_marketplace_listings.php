<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fb_marketplace_listings', function (Blueprint $table) {
            $table->json('accepted_title_price_baseline')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('fb_marketplace_listings', function (Blueprint $table) {
            $table->dropColumn('accepted_title_price_baseline');
        });
    }
};
