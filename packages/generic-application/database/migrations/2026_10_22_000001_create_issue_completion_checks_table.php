<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issue_completion_checks', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('issue_number');
            $table->dateTime('closed_at');
            $table->string('status', 32)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->string('report_url')->nullable();
            $table->string('reminder_url')->nullable();
            $table->dateTime('comment_attempted_at')->nullable();
            $table->dateTime('reopen_attempted_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['issue_number', 'closed_at']);
            $table->index(['status', 'closed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issue_completion_checks');
    }
};
