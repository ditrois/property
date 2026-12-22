<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Switch BufferAccount columns from the deprecated v1 REST API shape to
 * Buffer's GraphQL Personal-Key shape:
 *
 *   profile_ids → channel_ids   (Buffer renamed "profiles" to "channels")
 *   + organization_id           (channels query requires org id; we cache it
 *                                after Tes Koneksi so the form's dropdown
 *                                works without a second auth round-trip)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            $table->renameColumn('profile_ids', 'channel_ids');
        });
        Schema::table('buffer_accounts', function (Blueprint $table) {
            $table->string('organization_id')->nullable()->after('access_token');
        });
    }

    public function down(): void
    {
        Schema::table('buffer_accounts', function (Blueprint $table) {
            $table->dropColumn('organization_id');
        });
        Schema::table('buffer_accounts', function (Blueprint $table) {
            $table->renameColumn('channel_ids', 'profile_ids');
        });
    }
};
