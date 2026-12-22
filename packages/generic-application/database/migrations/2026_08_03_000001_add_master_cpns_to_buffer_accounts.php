<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('buffer_accounts', 'promote_master_cpns')) {
                $table->boolean('promote_master_cpns')->default(false)->after('jasa_drone_json');
            }
            if (! Schema::hasColumn('buffer_accounts', 'master_cpns_json')) {
                $table->longText('master_cpns_json')->nullable()->after('promote_master_cpns');
            }
            if (! Schema::hasColumn('buffer_accounts', 'test_image_url')) {
                $table->text('test_image_url')->nullable()->after('test_video_s3_key');
            }
        });
    }

    public function down(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            foreach (['promote_master_cpns', 'master_cpns_json', 'test_image_url'] as $column) {
                if (Schema::hasColumn('buffer_accounts', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
