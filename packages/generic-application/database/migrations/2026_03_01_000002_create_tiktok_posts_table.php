<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tiktok_posts')) {
            return;
        }

        Schema::create('tiktok_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->foreignId('tiktok_account_id')->nullable()->constrained('tiktok_accounts')->nullOnDelete();
            $table->text('script')->nullable();
            $table->string('audio_path')->nullable();
            $table->string('video_path')->nullable();
            $table->text('caption')->nullable();
            $table->string('tiktok_publish_id')->nullable();
            $table->string('tiktok_video_id')->nullable();
            $table->string('tiktok_url')->nullable();
            $table->string('status')->default('pending');
            $table->text('error_message')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('scheduled_at');
            $table->index(['property_id', 'status']);
            $table->index('tiktok_account_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tiktok_posts');
    }
};
