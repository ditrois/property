<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->timestamp('buyer_matching_analyzed_at')->nullable()->after('verified_at');
        });

        Schema::create('buyer_property_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('people_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('assigned_user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('score');
            $table->text('reason');
            $table->text('suggested_follow_up')->nullable();
            $table->string('github_issue_url')->nullable();
            $table->timestamps();

            $table->unique(['property_id', 'people_id']);
            $table->index(['property_id', 'assigned_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buyer_property_matches');

        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn('buyer_matching_analyzed_at');
        });
    }
};
