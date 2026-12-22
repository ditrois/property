<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('properties')
            ->where('id', 311)
            ->whereNull('posted_on_rumah123_at')
            ->update([
                'posted_on_rumah123_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Posting was verified on Rumah123; do not clear the canonical flag on rollback.
    }
};
