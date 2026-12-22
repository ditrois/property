<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auctions', function (Blueprint $table) {
            $table->boolean('social_posting_enabled')
                ->default(true)
                ->index()
                ->after('detail_incomplete');
            $table->text('social_posting_disabled_reason')
                ->nullable()
                ->after('social_posting_enabled');
            $table->timestamp('social_posting_disabled_at')
                ->nullable()
                ->after('social_posting_disabled_reason');
        });
    }

    public function down(): void
    {
        Schema::table('auctions', function (Blueprint $table) {
            $table->dropIndex(['social_posting_enabled']);
            $table->dropColumn([
                'social_posting_enabled',
                'social_posting_disabled_reason',
                'social_posting_disabled_at',
            ]);
        });
    }
};
