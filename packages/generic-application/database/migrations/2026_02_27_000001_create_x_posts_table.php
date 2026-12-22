<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('x_accounts')) {
            Schema::create('x_accounts', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('username')->nullable();
                $table->string('phone')->nullable();
                $table->string('caption_tone')->default('profesional');
                $table->string('api_key');
                $table->string('api_secret');
                $table->string('access_token');
                $table->string('access_token_secret');
                $table->string('bearer_token')->nullable();
                $table->boolean('is_active')->default(true);
                $table->integer('daily_limit')->default(10);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('x_posts')) {
            Schema::create('x_posts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
                $table->foreignId('x_account_id')->constrained('x_accounts')->cascadeOnDelete();
                $table->string('tweet_id')->nullable();
                $table->text('caption')->nullable();
                $table->json('media_ids')->nullable();
                $table->string('tweet_url')->nullable();
                $table->string('status')->default('pending');
                $table->text('error_message')->nullable();
                $table->timestamp('scheduled_at')->nullable();
                $table->timestamp('posted_at')->nullable();
                $table->timestamps();

                $table->index('status');
                $table->index('scheduled_at');
                $table->index(['property_id', 'status']);
                $table->index('x_account_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('x_posts');
        Schema::dropIfExists('x_accounts');
    }
};
