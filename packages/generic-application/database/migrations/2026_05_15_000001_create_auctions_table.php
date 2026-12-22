<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auctions', function (Blueprint $table) {
            $table->id();
            $table->string('external_id')->unique();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('category')->nullable();
            $table->string('province')->nullable();
            $table->string('kota')->nullable();
            $table->string('kecamatan')->nullable();
            $table->text('alamat')->nullable();
            $table->decimal('harga_limit', 18, 0)->default(0);
            $table->decimal('nilai_jaminan', 18, 0)->nullable();
            $table->dateTime('tanggal_lelang')->nullable();
            $table->dateTime('batas_akhir_penawaran')->nullable();
            $table->string('kpknl_name')->nullable();
            $table->longText('description')->nullable();
            $table->json('photos')->nullable();
            $table->json('source_payload')->nullable();
            $table->decimal('markup_price', 18, 0)->default(0);
            $table->decimal('markup_price_override', 18, 0)->nullable();
            $table->string('status')->default('active');
            $table->text('admin_notes')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
            $table->index('category');
            $table->index('province');
            $table->index('tanggal_lelang');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auctions');
    }
};
