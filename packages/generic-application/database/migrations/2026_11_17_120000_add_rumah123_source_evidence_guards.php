<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->json('rumah123_type_anchor')->nullable();
            $table->timestamp('rumah123_title_price_changed_at')->nullable();
        });

        // Compatibility metadata only: do not rewrite ad baselines, source facts,
        // updated_at, observations or activity history. Freeze type ONCE, never
        // substitute today's type again after a later sale/rent change.
        DB::table('properties')->select('id')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                DB::transaction(function () use ($row) {
                    $current = DB::table('properties')->where('id', $row->id)->lockForUpdate()->first();
                    if (! $current) {
                        return;
                    }
                    DB::table('properties')->where('id', $row->id)->update([
                        'rumah123_type_anchor' => $current->rumah123_type_anchor ?? json_encode(['type' => $current->type,
                            'recorded_at' => now()->utc()->toIso8601String(),
                            'kind' => 'schema_compatibility_only_not_ad_verification'], JSON_THROW_ON_ERROR),
                        'rumah123_title_price_changed_at' => $current->rumah123_title_price_changed_at ?? $current->updated_at,
                    ]);
                });
            }
        });
    }

    public function down(): void
    {
        Schema::table('properties', fn (Blueprint $table) => $table->dropColumn(['rumah123_type_anchor', 'rumah123_title_price_changed_at']));
    }
};
