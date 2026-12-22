<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('auctions')
            // Keep this historical threshold literal. A later business-rule
            // change must not silently alter what this already-run migration means.
            ->where('harga_limit', '>', 300_000_000)
            ->update([
                'status' => 'archived',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Intentionally irreversible: the previous status of each archived lot
        // is unknowable, and restoring all of them as active would republish
        // ended or manually archived inventory.
    }
};
