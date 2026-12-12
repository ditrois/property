<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Only the columns needed by the catalogue smoke suite; not a production schema.
Schema::create('locations', function (Blueprint $table): void {
    $table->id();
    $table->string('name');
    $table->string('slug')->nullable();
    $table->unsignedBigInteger('parent_id')->nullable();
    $table->string('full_path')->nullable();
    $table->softDeletes();
    $table->timestamps();
});

Schema::create('property_categories', function (Blueprint $table): void {
    $table->id();
    $table->string('name');
    $table->string('slug')->nullable();
    $table->string('image')->nullable();
    $table->unsignedBigInteger('parent_id')->nullable();
    $table->string('full_path')->nullable();
    $table->softDeletes();
    $table->timestamps();
});

Schema::create('properties', function (Blueprint $table): void {
    $table->id();
    $table->string('title');
    $table->string('slug')->unique();
    $table->string('type');
    $table->string('status');
    $table->string('priority')->nullable();
    $table->unsignedBigInteger('category_id')->nullable();
    $table->unsignedBigInteger('location_id')->nullable();
    $table->boolean('hide_price')->default(false);
    foreach (['harga_jual', 'harga_global', 'luas_tanah', 'luas_bangunan'] as $field) {
        $table->decimal($field, 18, 2)->nullable();
    }
    $table->string('harga_per')->nullable();
    foreach (['jumlah_kamar', 'jumlah_kamar_mandi', 'jumlah_lantai'] as $field) {
        $table->unsignedInteger($field)->nullable();
    }
    foreach (['photos', 'primary_image', 'photo_denah', 'video', 'selling_points', 'description'] as $field) {
        $table->text($field)->nullable();
    }
    $table->timestamp('verified_at')->nullable();
    $table->timestamp('status_updated_at')->nullable();
    $table->softDeletes();
    $table->timestamps();
});
