<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        // Replace the test-only nullable placeholder, not the source price.
        // VIRTUAL can be added without rebuilding properties or its FK children;
        // indexes materialize its numeric values for filtering and price sorting.
        DB::statement('DROP INDEX IF EXISTS properties_harga_global_idx');
        DB::statement('DROP INDEX IF EXISTS properties_status_harga_global_idx');
        DB::statement('ALTER TABLE properties DROP COLUMN harga_global');
        DB::statement("ALTER TABLE properties ADD COLUMN harga_global NUMERIC
            GENERATED ALWAYS AS (ROUND(CASE
                WHEN harga_per = 'are' AND luas_tanah IS NOT NULL
                    THEN harga_jual * luas_tanah / 100.0
                ELSE harga_jual END, 2)) VIRTUAL");
        DB::statement('CREATE INDEX properties_harga_global_idx ON properties (harga_global)');
        DB::statement('CREATE INDEX properties_status_harga_global_idx ON properties (status, harga_global)');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        // Preserve current derived values when returning to the old plain column.
        DB::statement('DROP INDEX properties_harga_global_idx');
        DB::statement('DROP INDEX properties_status_harga_global_idx');
        DB::statement('ALTER TABLE properties ADD COLUMN sqlite_total_price_rollback NUMERIC');
        DB::statement('UPDATE properties SET sqlite_total_price_rollback = harga_global');
        DB::statement('ALTER TABLE properties DROP COLUMN harga_global');
        DB::statement('ALTER TABLE properties RENAME COLUMN sqlite_total_price_rollback TO harga_global');
    }
};
