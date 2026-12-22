<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            // Change string columns to JSON to store multiple files
            $table->json('photo_shm')->nullable()->change();
            $table->json('photo_denah')->nullable()->change();
            $table->json('video')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            // Revert back to string columns if needed
            $table->string('photo_shm')->nullable()->change();
            $table->string('photo_denah')->nullable()->change();
            $table->string('video')->nullable()->change();
        });
    }
};
