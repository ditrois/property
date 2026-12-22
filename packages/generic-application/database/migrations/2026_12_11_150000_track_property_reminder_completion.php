<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_status_confirmations', function (Blueprint $table) {
            $table->string('confirmed_status')->default('Published');
        });
        Schema::create('property_status_reminder_issues', function (Blueprint $table) {
            $table->id();
            $table->string('issue_url')->unique();
            $table->json('members');
            $table->timestamp('warned_at');
            $table->string('status')->default('pending')->index();
            $table->timestamp('comment_attempted_at')->nullable();
            $table->string('comment_url')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_status_reminder_issues');
        Schema::table('property_status_confirmations', fn (Blueprint $table) => $table->dropColumn('confirmed_status'));
    }
};
