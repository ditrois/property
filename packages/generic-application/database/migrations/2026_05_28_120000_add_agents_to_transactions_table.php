<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('transactions', 'listing_agent_id')) {
                $table->foreignId('listing_agent_id')->nullable()->after('notaris_id')->constrained('people')->onDelete('set null');
            }
            if (! Schema::hasColumn('transactions', 'buyer_agent_id')) {
                $table->foreignId('buyer_agent_id')->nullable()->after('listing_agent_id')->constrained('people')->onDelete('set null');
            }
            if (! Schema::hasColumn('transactions', 'listing_agent_bagi_hasil_percentage')) {
                $table->decimal('listing_agent_bagi_hasil_percentage', 5, 2)->nullable()->default(0)->after('buyer_agent_id');
            }
            if (! Schema::hasColumn('transactions', 'buyer_agent_bagi_hasil_percentage')) {
                $table->decimal('buyer_agent_bagi_hasil_percentage', 5, 2)->nullable()->default(0)->after('listing_agent_bagi_hasil_percentage');
            }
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
            if (Schema::hasColumn('transactions', 'listing_agent_bagi_hasil_percentage')) {
                $table->dropColumn('listing_agent_bagi_hasil_percentage');
            }
            if (Schema::hasColumn('transactions', 'buyer_agent_bagi_hasil_percentage')) {
                $table->dropColumn('buyer_agent_bagi_hasil_percentage');
            }
        });
    }
};
