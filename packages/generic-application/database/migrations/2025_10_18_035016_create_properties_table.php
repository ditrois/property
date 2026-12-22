<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['Dijual', 'Disewakan']);
            $table->json('photos')->nullable(); // multiple property photos
            $table->string('photo_shm')->nullable();
            $table->string('photo_denah')->nullable();
            $table->string('video')->nullable();

            $table->decimal('harga_nett', 15, 2)->nullable();
            $table->decimal('harga_jual', 15, 2)->nullable();
            $table->string('komisi')->nullable();

            $table->foreignId('category_id')->nullable()->constrained('property_categories')->nullOnDelete();

            $table->decimal('luas_tanah', 10, 2)->nullable();
            $table->decimal('lebar_jalan', 5, 2)->nullable();
            $table->enum('akses_jalan', ['Mobil', 'Motor', 'Jalan setapak'])->nullable();
            $table->boolean('hook')->default(false);

            $table->decimal('lebar_depan', 10, 2)->nullable();
            $table->decimal('panjang', 10, 2)->nullable();

            // Detail Rumah
            $table->integer('jumlah_kamar')->nullable();
            $table->string('luas_kamar')->nullable();
            $table->integer('jumlah_kamar_mandi')->nullable();
            $table->string('daya_listrik')->nullable();
            $table->enum('air', ['PDAM', 'Air Sumur'])->nullable();
            $table->integer('jumlah_lantai')->nullable();
            $table->integer('carport')->nullable();

            $table->json('selling_points')->nullable();
            $table->string('link_gdrive')->nullable();
            $table->enum('status', ['Draft', 'Published', 'Sold', 'Cancel'])->default('Draft');
            $table->string('pajak')->nullable();
            $table->json('benefit_tambahan')->nullable();
            $table->text('detail_lainnya')->nullable();
            $table->string('link_gmaps')->nullable();

            $table->foreignId('property_lister_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('status_updated_at')->nullable();

            $table->timestamps();
        });

        // Pivot table untuk people terkait
        Schema::create('property_people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('people_id')->constrained('people')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_people');
        Schema::dropIfExists('properties');
    }
};
