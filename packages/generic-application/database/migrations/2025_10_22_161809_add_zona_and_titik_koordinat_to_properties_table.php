<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            if (!Schema::hasColumn('properties', 'zona')) {
                $table->string('zona')->nullable()->after('status');
            }
            if (!Schema::hasColumn('properties', 'titik_koordinat')) {
                $table->text('titik_koordinat')->nullable()->after('zona');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn(['zona', 'titik_koordinat']);
        });
    }
};
