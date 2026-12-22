<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facebook_page_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->foreignId('facebook_page_account_id')->constrained('facebook_page_accounts')->cascadeOnDelete();
            $table->string('fb_post_id')->nullable();
            $table->string('fb_url')->nullable();
            $table->text('caption')->nullable();
            $table->string('status')->default('pending');     // pending|processing|posted|failed
            $table->text('error_message')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index(['property_id', 'status']);
            $table->index('facebook_page_account_id');
        });

        Schema::create('instagram_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->foreignId('instagram_account_id')->constrained('instagram_accounts')->cascadeOnDelete();
            $table->string('ig_post_id')->nullable();
            $table->string('ig_url')->nullable();
            $table->text('caption')->nullable();
            $table->string('status')->default('pending');
            $table->text('error_message')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index(['property_id', 'status']);
            $table->index('instagram_account_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_posts');
        Schema::dropIfExists('facebook_page_posts');
    }
};
