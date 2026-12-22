<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ready_videos', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('storage_key')->unique();
            $table->string('thumbnail_key')->nullable();
            $table->string('scope')->default('single');
            $table->json('property_ids')->nullable();
            $table->boolean('contains_price')->default(false);
            $table->boolean('contains_contact')->default(false);
            $table->text('notes')->nullable();
            $table->string('status')->default('validating')->index();
            $table->string('sha256', 64)->nullable()->index();
            $table->json('media_info')->nullable();
            $table->text('error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('ready_video_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ready_video_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->text('caption');
            $table->json('targets');
            $table->dateTime('starts_at');
            $table->dateTime('expires_at')->nullable();
            $table->string('recurrence')->default('once');
            $table->unsignedInteger('interval_days')->default(1);
            $table->json('weekdays')->nullable();
            $table->string('month_end')->default('skip');
            $table->unsignedInteger('max_occurrences')->nullable();
            $table->string('status')->default('draft');
            $table->unsignedInteger('activation_version')->default(0);
            $table->dateTime('next_due_at')->nullable();
            $table->json('property_snapshot')->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'next_due_at']);
        });
        Schema::create('ready_video_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ready_video_campaign_id')->constrained()->restrictOnDelete();
            $table->foreignId('buffer_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel_id');
            $table->string('channel_service');
            $table->dateTime('due_at');
            $table->string('occurrence_key');
            $table->unsignedInteger('activation_version')->default(0);
            $table->text('caption');
            $table->string('media_sha256', 64);
            $table->json('property_ids')->nullable();
            $table->string('status')->default('scheduled');
            $table->string('buffer_post_id')->nullable();
            $table->text('external_url')->nullable();
            $table->text('reason')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->dateTime('last_checked_at')->nullable();
            $table->timestamps();
            $table->unique(['ready_video_campaign_id', 'due_at', 'channel_id'], 'ready_delivery_once');
            $table->index(['status', 'due_at']);
            $table->index(['status', 'last_checked_at']);
            $table->index(['buffer_account_id', 'due_at']);
            $table->index(['channel_id', 'media_sha256', 'due_at'], 'ready_delivery_duplicate');
        });
        Schema::create('ready_video_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ready_video_campaign_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->json('details')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ready_video_audits');
        Schema::dropIfExists('ready_video_deliveries');
        Schema::dropIfExists('ready_video_campaigns');
        Schema::dropIfExists('ready_videos');
    }
};
