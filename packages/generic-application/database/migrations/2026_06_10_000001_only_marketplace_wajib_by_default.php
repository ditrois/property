<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Issue #356 — the social media marketing role tasked with posting an admin's
 * property only ever posts to Facebook Marketplace, yet the post-create form
 * required a link for every platform. Flip the default so only Facebook
 * Marketplace stays mandatory (wajib=true) and every other platform becomes
 * optional (wajib=false). Admins can still toggle individual platforms back on.
 *
 * Idempotent / re-runnable: it only ever sets the wajib flag based on the
 * platform name, so running it twice yields the same state.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('social_media')->update(['wajib' => false]);
        DB::table('social_media')
            ->where('name', 'Facebook Marketplace')
            ->update(['wajib' => true]);
    }

    public function down(): void
    {
        // Restore the previous "everything mandatory" default.
        DB::table('social_media')->update(['wajib' => true]);
    }
};
