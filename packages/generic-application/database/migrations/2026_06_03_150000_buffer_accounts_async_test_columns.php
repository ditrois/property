<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Persist the bertahap test-post workflow on the BufferAccount row instead of
 * Livewire page state. Lets a queued GenerateBufferTestVideo job write the
 * result back so the FFmpeg work no longer blocks (and crashes) the Livewire
 * HTTP request.
 *
 *   test_status         idle | generating | ready | failed
 *   test_property_id    fk → properties (nullable; cleared on reset)
 *   test_video_s3_key   S3 key produced by PropertyVideoBuilder
 *   test_caption        cached caption text used for Step 2
 *   test_error          last error message if test_status = failed
 *   test_started_at     when Step 1 was clicked (used to surface stale runs)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            $table->string('test_status')->default('idle')->after('connected_at');
            $table->foreignId('test_property_id')->nullable()->after('test_status')
                ->constrained('properties')->nullOnDelete();
            $table->string('test_video_s3_key')->nullable()->after('test_property_id');
            $table->text('test_caption')->nullable()->after('test_video_s3_key');
            $table->text('test_error')->nullable()->after('test_caption');
            $table->timestamp('test_started_at')->nullable()->after('test_error');
        });
    }

    public function down(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('test_property_id');
            $table->dropColumn(['test_status', 'test_video_s3_key', 'test_caption', 'test_error', 'test_started_at']);
        });
    }
};
