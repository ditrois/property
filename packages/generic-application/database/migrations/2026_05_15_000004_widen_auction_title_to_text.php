<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Real lelang.go.id titles can list every suite/lot individually and
        // run well past 1000 chars. VARCHAR(255) was the default in the
        // initial migration; widen it to TEXT so the upstream payload fits.
        Schema::table('auctions', function (Blueprint $table) {
            $table->text('title')->change();
        });
    }

    public function down(): void
    {
        Schema::table('auctions', function (Blueprint $table) {
            $table->string('title')->change();
        });
    }
};
