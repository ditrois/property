<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buffer_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buffer_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('pending'); // pending | posted | failed
            $table->string('buffer_update_id')->nullable(); // Buffer's returned update id
            $table->string('video_s3_key')->nullable();    // generated video path
            $table->text('error_message')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            // Auto-post selector needs to skip recently-posted properties per
            // account, and the report UI needs to scan a user's history.
            $table->index(['buffer_account_id', 'property_id', 'posted_at']);
            $table->index(['buffer_account_id', 'created_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buffer_posts');
    }
};
