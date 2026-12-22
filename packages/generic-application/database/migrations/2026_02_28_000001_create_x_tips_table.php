<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('x_tips')) {
            Schema::create('x_tips', function (Blueprint $table) {
                $table->id();
                $table->text('content');
                $table->unsignedInteger('times_posted')->default(0);
                $table->timestamp('last_posted_at')->nullable();
                $table->timestamps();
            });
        }

        // Make property_id nullable so x_posts can store tips (no property)
        if (!Schema::hasColumn('x_posts', 'x_tip_id')) {
            Schema::table('x_posts', function (Blueprint $table) {
                $table->foreignId('property_id')->nullable()->change();
                $table->foreignId('x_tip_id')->nullable()->after('property_id')->constrained('x_tips')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('x_posts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('x_tip_id');
            $table->foreignId('property_id')->nullable(false)->change();
        });

        Schema::dropIfExists('x_tips');
    }
};
