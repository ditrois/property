<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->longText('value')->nullable();
            $table->timestamps();
        });

        // Preserve the first value entered before contractor media became a
        // shared setting. Per-account columns stay in place for a safe rolling
        // deploy, but runtime code no longer reads them.
        if (Schema::hasColumn('buffer_accounts', 'jasa_kontraktor_json')) {
            $legacy = DB::table('buffer_accounts')
                ->whereNotNull('jasa_kontraktor_json')
                ->where('jasa_kontraktor_json', '!=', '')
                ->orderBy('id')
                ->value('jasa_kontraktor_json');

            if (filled($legacy)) {
                DB::table('public_settings')->insert([
                    'key' => 'jasa_kontraktor_images',
                    'value' => $legacy,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('public_settings');
    }
};
