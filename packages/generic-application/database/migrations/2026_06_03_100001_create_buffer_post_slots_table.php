<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buffer_post_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buffer_account_id')->constrained()->cascadeOnDelete();
            $table->timestamp('scheduled_at');               // when this slot should fire
            $table->timestamp('claimed_at')->nullable();     // set by buffer:auto-post on dispatch
            $table->foreignId('buffer_post_id')->nullable()  // links the BufferPost row created
                ->constrained()->nullOnDelete();
            $table->timestamps();

            // Auto-post tick needs to find due-but-unclaimed slots fast.
            $table->index(['scheduled_at', 'claimed_at']);
            $table->index(['buffer_account_id', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buffer_post_slots');
    }
};
