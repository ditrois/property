<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_issue_runs', function (Blueprint $table) {
            $table->id();
            $table->string('task_id', 120);
            $table->string('scope', 120);
            $table->string('repository');
            $table->dateTime('occurrence_at');
            $table->string('status', 20);
            $table->string('issue_url')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->dateTime('post_attempted_at')->nullable();
            $table->dateTime('next_retry_at')->nullable();
            $table->timestamps();

            $table->unique(['task_id', 'scope', 'occurrence_at'], 'recurring_issue_occurrence_unique');
            $table->index(['status', 'next_retry_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_issue_runs');
    }
};
