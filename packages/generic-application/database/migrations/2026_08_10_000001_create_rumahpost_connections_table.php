<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rumahpost_connections', function (Blueprint $table) {
            $table->id();

            // Unique: one property user maps to exactly one RumahPost account.
            // Re-connecting replaces the previous connection rather than
            // creating a parallel one, so there is never ambiguity about
            // where a property syncs to.
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();

            $table->string('rumahpost_agent_id');
            $table->string('agent_name')->nullable();
            $table->string('agent_email')->nullable();

            // Long-lived, no refresh token: a revoked connection stops working
            // immediately rather than surviving to the next refresh.
            $table->text('access_token'); // encrypted via Eloquent cast

            // Null plan means nothing is selected — RumahPost archives
            // everything rather than assuming an allowance.
            $table->string('plan_code')->nullable();
            $table->unsignedInteger('max_active_listings')->nullable();

            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_sync_mode')->nullable();
            $table->unsignedInteger('last_synced_count')->nullable();
            $table->unsignedInteger('last_selected_count')->nullable();
            $table->unsignedInteger('last_archived_count')->nullable();

            // Property's own local rejections merged with the ones RumahPost
            // reports, so the settings page shows one list of things to fix.
            $table->json('last_rejected')->nullable();

            // How many properties a full sync had to drop at the 500 cap. A
            // silent truncation would read as "everything synced".
            $table->unsignedInteger('last_truncated_count')->nullable();

            $table->text('last_error')->nullable();
            $table->timestamp('last_error_at')->nullable();

            $table->timestamp('connected_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rumahpost_connections');
    }
};
