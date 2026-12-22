<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('threads_accounts', 'phone')) {
            Schema::table('threads_accounts', function (Blueprint $table) {
                $table->string('phone')->nullable()->after('username');
            });
        }

        if (!Schema::hasTable('threads_posts')) {
            Schema::create('threads_posts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
                $table->foreignId('threads_account_id')->constrained('threads_accounts')->cascadeOnDelete();
                $table->text('caption')->nullable();
                $table->string('threads_post_id')->nullable();
                $table->string('threads_url')->nullable();
                $table->string('status')->default('pending');
                $table->text('error_message')->nullable();
                $table->timestamp('scheduled_at')->nullable();
                $table->timestamp('posted_at')->nullable();
                $table->timestamps();

                $table->index('status');
                $table->index('scheduled_at');
                $table->index(['property_id', 'status']);
                $table->index('threads_account_id');
            });
        }

        if (Schema::hasColumn('x_posts', 'threads_post_id')) {
            Schema::table('x_posts', function (Blueprint $table) {
                $table->dropColumn(['threads_post_id', 'threads_url']);
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasColumn('x_posts', 'threads_post_id')) {
            Schema::table('x_posts', function (Blueprint $table) {
                $table->string('threads_post_id')->nullable()->after('tweet_url');
                $table->string('threads_url')->nullable()->after('threads_post_id');
            });
        }

        Schema::dropIfExists('threads_posts');

        if (Schema::hasColumn('threads_accounts', 'phone')) {
            Schema::table('threads_accounts', function (Blueprint $table) {
                $table->dropColumn('phone');
            });
        }
    }
};
