<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('github_username')->nullable()->after('email')->index();
        });
        $knownUsers = [\App\Support\RuntimeData::text('extension.texts.T_d02b9e74d95507862e084234') => [\App\Support\RuntimeData::text('extension.texts.T_dfefcbc08599c51d205a5cbb')], \App\Support\RuntimeData::text('extension.texts.T_ee0d440fbd4ee292b501c90a') => ['premananda'], \App\Support\RuntimeData::text('extension.texts.T_a1aa8545a4b899e3ca0e7493') => ['kadekfitri', \App\Support\RuntimeData::text('extension.texts.T_737887f9a5f77ea0501fe480')], \App\Support\RuntimeData::text('extension.texts.T_3546a55d26d01005eefc4a12') => ['wayandevi']];
        foreach ($knownUsers as $githubUsername => $needles) {
            DB::table('users')->whereNull('github_username')->where(function ($query) use ($needles) {
                foreach ($needles as $needle) {
                    $query->orWhereRaw("LOWER(REPLACE(name, ' ', '')) LIKE ?", ["%{$needle}%"])->orWhereRaw('LOWER(email) LIKE ?', ["%{$needle}%"]);
                }
            })->update(['github_username' => $githubUsername]);
        }
    }
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('github_username');
        });
    }
};
