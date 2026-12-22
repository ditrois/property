<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', fn (Blueprint $table) => $table->timestamp('fb_title_price_changed_at')->nullable());
        // Conservative initial clock, not proof of an external ad verification.
        // SQL metadata backfill preserves updated_at, facts and activity history.
        DB::table('properties')->whereNull('fb_title_price_changed_at')
            ->update(['fb_title_price_changed_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('properties', fn (Blueprint $table) => $table->dropColumn('fb_title_price_changed_at'));
    }
};
