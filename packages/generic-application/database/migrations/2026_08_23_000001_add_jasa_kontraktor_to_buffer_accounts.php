<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('buffer_accounts', 'promote_jasa_kontraktor')) {
                $table->boolean('promote_jasa_kontraktor')->default(false)->after('promote_patok_bpn');
            }
            if (! Schema::hasColumn('buffer_accounts', 'jasa_kontraktor_json')) {
                $table->longText('jasa_kontraktor_json')->nullable()->after('promote_jasa_kontraktor');
            }
        });
    }

    public function down(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            foreach (['jasa_kontraktor_json', 'promote_jasa_kontraktor'] as $column) {
                if (Schema::hasColumn('buffer_accounts', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
