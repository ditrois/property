<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kas_units', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->timestamps();
        });

        $now = now();

        DB::table('kas_units')->insert([
            ['name' => 'Property', 'slug' => 'property', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Patok', 'slug' => 'patok', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Drone', 'slug' => 'drone', 'created_at' => $now, 'updated_at' => $now],
        ]);

        Schema::table('kas', function (Blueprint $table) {
            $table->foreignId('kas_unit_id')
                ->nullable()
                ->after('category')
                ->constrained('kas_units')
                ->nullOnDelete();
        });

        // Existing entries predate unit tracking and belong to the core
        // Property operation, so they remain visible under that unit.
        DB::table('kas')
            ->update(['kas_unit_id' => DB::table('kas_units')->where('slug', 'property')->value('id')]);
    }

    public function down(): void
    {
        Schema::table('kas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kas_unit_id');
        });

        Schema::dropIfExists('kas_units');
    }
};
