<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instagram_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            // IG Business accounts always sit behind a Facebook Page. Keep
            // the link so we can refresh the IG-side token whenever the
            // Page's token cycles.
            $table->foreignId('facebook_page_account_id')
                ->nullable()
                ->constrained('facebook_page_accounts')
                ->nullOnDelete();

            $table->string('ig_user_id');       // {ig-user-id} for Graph calls
            $table->string('username')->nullable();
            $table->string('name')->nullable();
            $table->string('phone')->nullable();

            // For IG publishing we use the PAGE access token (same one stored
            // on the linked facebook_page_account). Mirrored here so the job
            // doesn't have to join through to fetch it.
            $table->text('access_token');

            $table->boolean('is_active')->default(true);
            $table->string('connected_via')->default('oauth');
            $table->timestamp('connected_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'ig_user_id']);
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_accounts');
    }
};
