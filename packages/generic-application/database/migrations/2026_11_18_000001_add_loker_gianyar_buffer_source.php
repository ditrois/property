<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loker_gianyar_listings', function (Blueprint $table) {
            $table->id();
            $table->json('images');
            $table->text('details');
            $table->timestamp('created_at')->index();
        });
        Schema::table('buffer_accounts', function (Blueprint $table) {
            $table->boolean('promote_loker_gianyar')->default(false);
        });
        Schema::table('buffer_posts', function (Blueprint $table) {
            // Keep the source ID in history even after an API deletion.
            $table->unsignedBigInteger('loker_gianyar_listing_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('buffer_posts', fn (Blueprint $table) => $table->dropColumn('loker_gianyar_listing_id'));
        Schema::table('buffer_accounts', fn (Blueprint $table) => $table->dropColumn('promote_loker_gianyar'));
        Schema::dropIfExists('loker_gianyar_listings');
    }
};
