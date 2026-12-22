<?php

use App\Models\MarketplacePropertyCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_property_codes')) {
            Schema::create('marketplace_property_codes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('property_id')->unique();
                $table->string('code', 3)->unique();
                $table->timestamps();
            });
        }
        // Include soft-deleted properties, without triggering property export/sync jobs.
        DB::table('properties')->select('id')->orderBy('id')->chunkById(100, function ($properties) {
            foreach ($properties as $property) {
                MarketplacePropertyCode::allocate($property->id);
            }
        });
    }

    public function down(): void
    {
        // Codes are permanent public references. Keep this allocation registry on rollback.
    }
};
