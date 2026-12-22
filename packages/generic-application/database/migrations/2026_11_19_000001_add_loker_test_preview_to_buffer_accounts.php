<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_accounts', fn (Blueprint $table) => $table->json('test_loker_preview')->nullable());
    }

    public function down(): void
    {
        Schema::table('buffer_accounts', fn (Blueprint $table) => $table->dropColumn('test_loker_preview'));
    }
};
