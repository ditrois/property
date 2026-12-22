<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'posting_sosmed_as_id')) {
                $table->foreignId('posting_sosmed_as_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'posting_sosmed_as_id')) {
                $table->dropForeign(['posting_sosmed_as_id']);
                $table->dropColumn('posting_sosmed_as_id');
            }
        });
    }
};
