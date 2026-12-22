<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ready-to-post Jasa Drone videos for Buffer accounts.
 *
 * The operator pastes JSON containing public video URLs. One random video is
 * selected for each daily post slot and sent directly to Buffer without FFmpeg.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('buffer_accounts', 'promote_jasa_drone')) {
                $table->boolean('promote_jasa_drone')->default(false)->after('sosmed_kos_json');
            }
            if (! Schema::hasColumn('buffer_accounts', 'jasa_drone_json')) {
                $table->longText('jasa_drone_json')->nullable()->after('promote_jasa_drone');
            }
        });
    }

    public function down(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            foreach (['promote_jasa_drone', 'jasa_drone_json'] as $column) {
                if (Schema::hasColumn('buffer_accounts', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
