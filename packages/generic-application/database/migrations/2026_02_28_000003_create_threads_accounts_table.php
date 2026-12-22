<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('threads_accounts')) {
            Schema::create('threads_accounts', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('username')->nullable();
                $table->string('threads_user_id');
                $table->text('threads_access_token');
                $table->timestamp('threads_token_expires_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // Remove threads fields from x_accounts and add FK to threads_accounts
        if (Schema::hasColumn('x_accounts', 'threads_user_id')) {
            Schema::table('x_accounts', function (Blueprint $table) {
                $table->dropColumn(['threads_user_id', 'threads_access_token', 'threads_token_expires_at']);
            });
        }

        if (!Schema::hasColumn('x_accounts', 'threads_account_id')) {
            Schema::table('x_accounts', function (Blueprint $table) {
                $table->foreignId('threads_account_id')->nullable()->constrained('threads_accounts')->nullOnDelete();
                $table->string('community_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('x_accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('threads_account_id');
            $table->dropColumn('community_id');
            $table->string('threads_user_id')->nullable()->after('daily_limit');
            $table->text('threads_access_token')->nullable()->after('threads_user_id');
            $table->timestamp('threads_token_expires_at')->nullable()->after('threads_access_token');
        });

        Schema::dropIfExists('threads_accounts');
    }
};
