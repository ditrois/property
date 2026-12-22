<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_status_confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('photos');
            $table->timestamp('confirmed_at');
            $table->timestamps();
            $table->index(['property_id', 'confirmed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_status_confirmations');
    }
};
