<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->timestamp('verified_at')->nullable()->after('status_updated_at');
        });

        // Backfill: any property that has ever been Published is treated
        // as already verified, so existing data keeps working.
        DB::table('properties')
            ->whereIn('status', ['Published', 'Sold', 'Cancel'])
            ->update(['verified_at' => DB::raw('COALESCE(status_updated_at, updated_at, created_at)')]);
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn('verified_at');
        });
    }
};
