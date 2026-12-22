<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_posts', function (Blueprint $table) {
            $table->string('processing_stage')->nullable()->after('status');
            $table->json('channel_results')->nullable()->after('error_message');
            $table->unsignedSmallInteger('attempt_count')->default(0)->after('channel_results');
            $table->timestamp('started_at')->nullable()->after('scheduled_at');
            $table->timestamp('failed_at')->nullable()->after('posted_at');

            $table->index(['status', 'scheduled_at']);
            $table->index(['processing_stage', 'scheduled_at']);
        });

        // The morning slot generator may already have run before this deploy.
        // Link today's untracked slots immediately so the dashboard includes
        // both the remaining schedule and any tick that was already missed.
        if (Schema::hasTable('buffer_post_slots')) {
            DB::table('buffer_post_slots')
                ->whereNull('buffer_post_id')
                ->where('scheduled_at', '>=', now(config('app.timezone'))->startOfDay())
                ->orderBy('id')
                ->chunkById(100, function ($slots): void {
                    foreach ($slots as $slot) {
                        $postId = DB::table('buffer_posts')->insertGetId([
                            'buffer_account_id' => $slot->buffer_account_id,
                            'property_id' => null,
                            'status' => 'pending',
                            'processing_stage' => 'scheduled',
                            'attempt_count' => 0,
                            'scheduled_at' => $slot->scheduled_at,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);

                        $linked = DB::table('buffer_post_slots')
                            ->where('id', $slot->id)
                            ->whereNull('buffer_post_id')
                            ->update(['buffer_post_id' => $postId, 'updated_at' => now()]);

                        if ($linked === 0) {
                            DB::table('buffer_posts')->where('id', $postId)->delete();
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::table('buffer_posts', function (Blueprint $table) {
            $table->dropIndex(['status', 'scheduled_at']);
            $table->dropIndex(['processing_stage', 'scheduled_at']);
            $table->dropColumn([
                'processing_stage',
                'channel_results',
                'attempt_count',
                'started_at',
                'failed_at',
            ]);
        });
    }
};
