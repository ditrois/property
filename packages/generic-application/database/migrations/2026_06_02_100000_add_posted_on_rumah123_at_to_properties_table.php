<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            if (! Schema::hasColumn('properties', 'posted_on_rumah123_at')) {
                $table->timestamp('posted_on_rumah123_at')->nullable()->after('verified_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            if (Schema::hasColumn('properties', 'posted_on_rumah123_at')) {
                $table->dropColumn('posted_on_rumah123_at');
            }
        });
    }
};
