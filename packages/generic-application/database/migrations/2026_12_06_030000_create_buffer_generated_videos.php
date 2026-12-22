<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buffer_generated_videos', function (Blueprint $table) {
            $table->id();
            $table->string('disk');
            $table->string('video_key');
            $table->string('origin'); // generated intent, or discovered legacy file
            $table->string('state'); // uploading, ready, upload_failed, review, deleted
            $table->unsignedBigInteger('bytes')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamp('storage_modified_at')->nullable();
            $table->timestamp('deleted_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['disk', 'video_key'], 'buffer_generated_video_location');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buffer_generated_videos');
    }
};
