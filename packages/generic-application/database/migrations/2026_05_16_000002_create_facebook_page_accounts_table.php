<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facebook_page_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            $table->string('page_id');         // FB Page numeric id
            $table->string('name');
            $table->string('category')->nullable();
            $table->string('phone')->nullable();

            // Page access token is what we use to publish; derived from the
            // user's long-lived token via GET /me/accounts. Lasts as long as
            // the user keeps the app authorised.
            $table->text('page_access_token');
            // Long-lived user token (60 days), kept so we can refresh page
            // tokens via /me/accounts before it expires.
            $table->text('user_access_token');
            $table->timestamp('user_token_expires_at')->nullable();

            $table->boolean('is_active')->default(true);
            $table->string('connected_via')->default('oauth');
            $table->timestamp('connected_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'page_id']);
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facebook_page_accounts');
    }
};
