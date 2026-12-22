<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_car_dealers', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->boolean('source_approved')->default(false);
            $table->text('approval_evidence')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->text('last_error')->nullable();
            $table->json('sync_receipt')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });
        Schema::create('sales_car_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dealer_id')->constrained('sales_car_dealers');
            $table->string('source_id', 80);
            $table->string('source_url', 500);
            $table->json('source_snapshot');
            $table->char('source_hash', 64);
            $table->string('source_status')->default('listed');
            $table->string('availability_override')->nullable();
            $table->text('availability_evidence')->nullable();
            $table->text('hold')->nullable();
            $table->boolean('protected')->default(false);
            $table->timestamp('last_seen_at');
            $table->timestamp('source_changed_at');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['dealer_id', 'source_id']);
        });
        Schema::create('sales_car_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('sales_car_units');
            $table->string('seller_id', 40);
            $table->string('item_id', 40)->nullable()->unique();
            $table->string('url', 500)->nullable();
            $table->string('status')->default('reserved');
            $table->boolean('protected')->default(false);
            $table->text('hold')->nullable();
            $table->text('evidence');
            $table->json('applied_snapshot')->nullable();
            $table->char('applied_hash', 64)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('observed_at')->nullable();
            $table->timestamp('owner_verified_at')->nullable();
            $table->timestamp('buyer_verified_at')->nullable();
            $table->string('buyer_seller_id', 40)->nullable();
            $table->timestamp('last_negative_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->index(['unit_id', 'seller_id']);
        });
        Schema::create('sales_car_events', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type');
            $table->unsignedBigInteger('entity_id');
            $table->string('action');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after');
            $table->text('evidence');
            $table->timestamp('created_at');
            $table->index(['entity_type', 'entity_id']);
        });
        DB::table('sales_car_dealers')->insert(['key' => 'willy-mobilindo', 'name' => 'Willy Mobilindo',
            'source_approved' => false, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Operational mappings/history are never removed by a routine rollback.
        throw new RuntimeException('Sales car inventory rollback requires an explicit reviewed data-retention plan.');
    }
};
