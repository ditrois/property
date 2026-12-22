<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('properties')
            ->whereIn('id', [319, 320])
            ->whereNull('posted_on_rumah123_at')
            ->update([
                'posted_on_rumah123_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Both postings were verified on Rumah123; keep the canonical flags on rollback.
    }
};
