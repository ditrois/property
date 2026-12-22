<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auction_deals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auction_id')->constrained('auctions')->cascadeOnDelete();
            $table->foreignId('buyer_person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->foreignId('agent_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('buyer_name')->nullable();
            $table->string('buyer_phone')->nullable();

            $table->decimal('markup_price_agreed', 18, 0);
            $table->decimal('upfront_fee_amount', 18, 0)->default(5_000_000);
            $table->timestamp('upfront_fee_paid_at')->nullable();

            $table->timestamp('agreement_signed_at')->nullable();
            $table->string('agreement_file_path')->nullable();

            $table->decimal('down_payment_amount', 18, 0)->nullable();
            $table->timestamp('down_payment_paid_at')->nullable();

            $table->decimal('max_bid_amount', 18, 0);

            $table->string('bid_status')->default('not_started');
            $table->decimal('win_price', 18, 0)->nullable();
            $table->decimal('commission_amount', 18, 0)->nullable();

            $table->string('settlement_status')->default('pending');

            $table->string('status')->default('lead');
            $table->longText('notes')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
            $table->index('bid_status');
            $table->index('settlement_status');
            $table->index(['auction_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auction_deals');
    }
};
