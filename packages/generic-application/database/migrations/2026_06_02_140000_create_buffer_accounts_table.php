<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buffer_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name'); // human label, e.g. "Akun Buffer Devi"
            $table->text('access_token'); // Buffer personal access token (encrypted via Eloquent cast)
            $table->json('profile_ids')->nullable(); // selected Buffer profile/channel IDs to post to
            $table->unsignedSmallInteger('posts_per_day')->default(3);
            $table->boolean('is_active')->default(false);
            $table->timestamp('connected_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buffer_accounts');
    }
};
