<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            if (Schema::hasColumn('transactions', 'listing_agent_id')) {
                $table->dropForeign(['listing_agent_id']);
                $table->dropColumn('listing_agent_id');
            }
            if (Schema::hasColumn('transactions', 'buyer_agent_id')) {
                $table->dropForeign(['buyer_agent_id']);
                $table->dropColumn('buyer_agent_id');
            }
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('listing_agent_id')->nullable()->after('notaris_id')->constrained('users')->onDelete('set null');
            $table->foreignId('buyer_agent_id')->nullable()->after('listing_agent_id')->constrained('users')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            if (Schema::hasColumn('transactions', 'listing_agent_id')) {
                $table->dropForeign(['listing_agent_id']);
                $table->dropColumn('listing_agent_id');
            }
            if (Schema::hasColumn('transactions', 'buyer_agent_id')) {
                $table->dropForeign(['buyer_agent_id']);
                $table->dropColumn('buyer_agent_id');
            }
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('listing_agent_id')->nullable()->after('notaris_id')->constrained('people')->onDelete('set null');
            $table->foreignId('buyer_agent_id')->nullable()->after('listing_agent_id')->constrained('people')->onDelete('set null');
        });
    }
};
