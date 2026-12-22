<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fb_marketplace_reference_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reference_id')->unique()->constrained('fb_marketplace_listings')->restrictOnDelete();
            $table->foreignId('marketplace_id')->unique()->constrained('fb_marketplace_listings')->restrictOnDelete();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('seller_id', 32);
            $table->unsignedInteger('reference_version');
            $table->json('receipt');
            $table->string('fingerprint', 64)->unique();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fb_marketplace_reference_links');
    }
};
