<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('threads_accounts', function (Blueprint $table) {
            // Owner of the connection. Nullable so existing manual-paste rows
            // (system-shared accounts) keep working without surprise data loss.
            $table->foreignId('user_id')
                ->nullable()
                ->after('id')
                ->constrained('users')
                ->nullOnDelete();

            // Audit trail: did this account come from the OAuth flow or
            // from an admin manually pasting a token?
            $table->string('connected_via')->default('manual')->after('is_active');

            // When did the OAuth round-trip complete? Different from
            // created_at because an admin might also manually create.
            $table->timestamp('connected_at')->nullable()->after('connected_via');

            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('threads_accounts', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropIndex(['user_id']);
            $table->dropColumn(['user_id', 'connected_via', 'connected_at']);
        });
    }
};
