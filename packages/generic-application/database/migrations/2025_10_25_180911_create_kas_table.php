<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('kas')) {
            return;
        }

        Schema::create('kas', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['income', 'expense']); // pendapatan atau pengeluaran
            $table->decimal('amount', 15, 2);
            $table->string('description');
            $table->text('notes')->nullable();
            $table->date('transaction_date');
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->onDelete('set null'); // Link to transaction if from commission payment
            $table->string('category')->nullable(); // e.g., 'commission', 'profit_sharing', 'other'
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kas');
    }
};
