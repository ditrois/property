<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->string('category')->change();
        });
    }

    public function down(): void
    {
        if (\DB::getDriverName() !== 'mysql') {
            return;
        }

        \DB::statement("ALTER TABLE people MODIFY COLUMN category ENUM('Buyer', 'Broker', 'Developer', 'Bank', 'Owner') NOT NULL");
    }
};
