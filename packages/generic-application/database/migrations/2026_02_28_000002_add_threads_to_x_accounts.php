<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('x_accounts', 'threads_user_id')) {
            Schema::table('x_accounts', function (Blueprint $table) {
                $table->string('threads_user_id')->nullable()->after('daily_limit');
                $table->text('threads_access_token')->nullable()->after('threads_user_id');
                $table->timestamp('threads_token_expires_at')->nullable()->after('threads_access_token');
            });
        }

        if (!Schema::hasColumn('x_posts', 'threads_post_id')) {
            Schema::table('x_posts', function (Blueprint $table) {
                $table->string('threads_post_id')->nullable()->after('tweet_url');
                $table->string('threads_url')->nullable()->after('threads_post_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('x_accounts', function (Blueprint $table) {
            $table->dropColumn(['threads_user_id', 'threads_access_token', 'threads_token_expires_at']);
        });

        Schema::table('x_posts', function (Blueprint $table) {
            $table->dropColumn(['threads_post_id', 'threads_url']);
        });
    }
};
