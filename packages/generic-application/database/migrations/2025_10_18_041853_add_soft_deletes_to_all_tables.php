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
        Schema::table('users', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('locations', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('property_categories', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('people', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('social_media', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('locations', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('property_categories', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('people', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('social_media', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
