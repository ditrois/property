<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_issue_state_chunks', function (Blueprint $table) {
            $table->char('sha256', 64)->primary();
            $table->mediumText('data');
        });
    }

    public function down(): void
    {
        // Manifests and recovery snapshots share immutable chunks. Do not drop
        // data while any state could reference it; rollback needs a reviewed export.
        throw new RuntimeException('Export and migrate chunked states before rolling back this storage migration.');
    }
};
