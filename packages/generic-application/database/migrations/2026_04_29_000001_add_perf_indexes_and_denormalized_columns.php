<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->index('status', 'properties_status_idx');
            $table->index(['status', 'category_id'], 'properties_status_category_idx');
            $table->index(['status', 'location_id'], 'properties_status_location_idx');
        });

        Schema::table('locations', function (Blueprint $table) {
            $table->index('parent_id', 'locations_parent_id_idx');
            $table->string('full_path', 512)->nullable()->after('name');
        });

        Schema::table('property_categories', function (Blueprint $table) {
            $table->index('parent_id', 'property_categories_parent_id_idx');
            $table->string('full_path', 512)->nullable()->after('name');
        });

        if (! Schema::hasColumn('properties', 'harga_global')) {
            $driver = DB::getDriverName();

            if ($driver === 'mysql') {
                DB::statement("
                    ALTER TABLE properties
                    ADD COLUMN harga_global DECIMAL(20,2)
                    GENERATED ALWAYS AS (
                        CASE
                            WHEN harga_per = 'are' AND luas_tanah IS NOT NULL
                                THEN harga_jual * luas_tanah / 100
                            ELSE harga_jual
                        END
                    ) STORED
                ");

                DB::statement('CREATE INDEX properties_harga_global_idx ON properties (harga_global)');
                DB::statement('CREATE INDEX properties_status_harga_global_idx ON properties (status, harga_global)');
            } else {
                // SQLite (test suite) cannot add generated columns via
                // ALTER TABLE, so fall back to a plain nullable column.
                // Reads still work; sort order on harga_global is null-stable.
                Schema::table('properties', function (Blueprint $table) {
                    $table->decimal('harga_global', 20, 2)->nullable()->after('harga_jual');
                });
            }
        }

        $this->backfillFullPath('locations');
        $this->backfillFullPath('property_categories');
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropIndex('properties_status_idx');
            $table->dropIndex('properties_status_category_idx');
            $table->dropIndex('properties_status_location_idx');
        });

        if (Schema::hasColumn('properties', 'harga_global')) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement('DROP INDEX properties_harga_global_idx ON properties');
                DB::statement('DROP INDEX properties_status_harga_global_idx ON properties');
                DB::statement('ALTER TABLE properties DROP COLUMN harga_global');
            } else {
                Schema::table('properties', function (Blueprint $table) {
                    $table->dropColumn('harga_global');
                });
            }
        }

        Schema::table('locations', function (Blueprint $table) {
            $table->dropIndex('locations_parent_id_idx');
            $table->dropColumn('full_path');
        });

        Schema::table('property_categories', function (Blueprint $table) {
            $table->dropIndex('property_categories_parent_id_idx');
            $table->dropColumn('full_path');
        });
    }

    private function backfillFullPath(string $table): void
    {
        $rows = DB::table($table)->select('id', 'name', 'parent_id')->get();
        $byId = $rows->keyBy('id');

        foreach ($rows as $row) {
            $path = [];
            $current = $row;
            $guard = 0;
            while ($current && $guard++ < 32) {
                array_unshift($path, $current->name);
                $current = $current->parent_id ? ($byId[$current->parent_id] ?? null) : null;
            }
            DB::table($table)->where('id', $row->id)->update([
                'full_path' => implode(' → ', $path),
            ]);
        }
    }
};
