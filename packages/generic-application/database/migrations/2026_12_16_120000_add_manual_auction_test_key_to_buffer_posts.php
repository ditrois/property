<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_posts', fn (Blueprint $table) => $table->string('manual_auction_test_key', 64)->nullable()->unique());
        Schema::table('buffer_video_submissions', fn (Blueprint $table) => $table->timestamp('confirmed_rejected_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('buffer_video_submissions', fn (Blueprint $table) => $table->dropColumn('confirmed_rejected_at'));
        Schema::table('buffer_posts', function (Blueprint $table) {
            $table->dropUnique(['manual_auction_test_key']);
            $table->dropColumn('manual_auction_test_key');
        });
    }
};
