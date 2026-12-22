<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buffer_video_submissions', function (Blueprint $table) {
            $table->id();
            // Keep the receipt even if an account/post is later removed.
            $table->unsignedBigInteger('buffer_account_id')->index();
            $table->string('video_key')->index();
            $table->string('channel_id');
            $table->string('buffer_post_id')->nullable();
            $table->boolean('outcome_uncertain')->default(false);
            $table->timestamp('deleted_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buffer_video_submissions');
    }
};
