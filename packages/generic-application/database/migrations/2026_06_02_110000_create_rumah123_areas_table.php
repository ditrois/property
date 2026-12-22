<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rumah123_areas', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary(); // rumah123's own area_id, kept as-is
            $table->string('province_name');
            $table->string('city_name');
            $table->string('area_name');
            $table->timestamps();

            $table->index('province_name');
            $table->index(['city_name', 'area_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rumah123_areas');
    }
};
