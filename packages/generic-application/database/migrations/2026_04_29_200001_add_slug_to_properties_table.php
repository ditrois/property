<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->string('slug', 191)->nullable()->after('title');
        });

        $taken = [];
        DB::table('properties')
            ->select('id', 'title')
            ->orderBy('id')
            ->each(function ($row) use (&$taken) {
                $base = Str::slug($row->title ?? '') ?: 'properti-' . $row->id;
                $slug = $base;
                $suffix = 1;
                while (in_array($slug, $taken, true)) {
                    $slug = $base . '-' . $suffix++;
                }
                $taken[] = $slug;
                DB::table('properties')->where('id', $row->id)->update(['slug' => $slug]);
            });

        Schema::table('properties', function (Blueprint $table) {
            $table->string('slug', 191)->nullable(false)->change();
            $table->unique('slug', 'properties_slug_unique');
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropUnique('properties_slug_unique');
            $table->dropColumn('slug');
        });
    }
};
