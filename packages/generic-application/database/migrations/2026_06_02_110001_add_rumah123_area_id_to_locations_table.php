<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            if (! Schema::hasColumn('locations', 'rumah123_area_id')) {
                $table->unsignedInteger('rumah123_area_id')->nullable()->after('full_path');
                $table->index('rumah123_area_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            if (Schema::hasColumn('locations', 'rumah123_area_id')) {
                $table->dropIndex(['rumah123_area_id']);
                $table->dropColumn('rumah123_area_id');
            }
        });
    }
};
