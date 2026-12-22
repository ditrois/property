<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->json('property_categories_interest')->nullable()->after('property_interest');
            $table->json('locations_interest')->nullable()->after('location_interest');
            $table->text('location_interest_details')->nullable()->after('locations_interest');
            $table->unsignedInteger('min_luas_tanah')->nullable()->after('max_budget');
            $table->unsignedInteger('max_luas_tanah')->nullable()->after('min_luas_tanah');
            $table->string('buyer_status', 50)->nullable()->after('max_luas_tanah');
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropColumn([
                'property_categories_interest',
                'locations_interest',
                'location_interest_details',
                'min_luas_tanah',
                'max_luas_tanah',
                'buyer_status',
            ]);
        });
    }
};
