<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fb_marketplace_properties', function (Blueprint $table) {
            $table->id();
            // Keep issue/outbox history even if a source without listing history is force-deleted.
            $table->unsignedBigInteger('property_id')->unique();
            $table->string('origin')->default('new');
            $table->string('issue_state')->default('pending');
            $table->string('issue_url')->nullable();
            $table->text('issue_error')->nullable();
            $table->timestamp('post_started_at')->nullable();
            $table->timestamps();
        });
        Schema::create('fb_marketplace_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('seller_id', 32)->index();
            $table->string('item_id', 32)->unique();
            $table->string('url');
            $table->string('status')->default('unknown');
            $table->boolean('approval_verified')->default(false);
            $table->boolean('baseline_verified')->default(false);
            $table->boolean('protected')->default(false);
            $table->boolean('legacy')->default(false);
            $table->json('source_snapshot')->nullable();
            $table->json('legacy_payload')->nullable();
            $table->text('evidence')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('observed_at')->nullable();
            $table->timestamp('owner_verified_at')->nullable();
            $table->timestamp('buyer_verified_at')->nullable();
            $table->string('buyer_seller_id', 32)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->index(['property_id', 'seller_id']);
        });
        Schema::create('fb_marketplace_listing_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('fb_marketplace_listings')->restrictOnDelete();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('kind');
            $table->json('before')->nullable();
            $table->json('after');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fb_marketplace_listing_events');
        Schema::dropIfExists('fb_marketplace_listings');
        Schema::dropIfExists('fb_marketplace_properties');
    }
};
