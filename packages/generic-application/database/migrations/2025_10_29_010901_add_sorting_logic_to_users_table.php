<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'sorting_logic')) {
                $table->string('sorting_logic')->default('default')->after('role');
            }
            if (!Schema::hasColumn('users', 'sorting_randomized_at')) {
                $table->timestamp('sorting_randomized_at')->nullable()->after('sorting_logic');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['sorting_logic', 'sorting_randomized_at']);
        });
    }
};
