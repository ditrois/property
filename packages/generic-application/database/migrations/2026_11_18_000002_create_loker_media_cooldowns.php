<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loker_media_cooldowns', function (Blueprint $table) {
            $table->foreignId('listing_id')->primary()->constrained('loker_gianyar_listings')->cascadeOnDelete();
            $table->timestamp('retry_after')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loker_media_cooldowns');
    }
};
