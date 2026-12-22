<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auctions', function (Blueprint $table) {
            // IDs needed to compute the public lelang.go.id detail URL:
            //   https://lelang.go.id/kpknl/{unit_kerja_id}/detail-auction/{lot_lelang_id}
            $table->string('lot_lelang_id')->nullable()->after('external_id');
            $table->string('unit_kerja_id')->nullable()->after('lot_lelang_id');

            // From the detail endpoint /api/v1/landing-page/info/{lotLelangId}
            $table->string('kode_lot')->nullable()->after('kpknl_name');

            $table->string('seller_name')->nullable()->after('description');
            $table->string('seller_phone')->nullable()->after('seller_name');
            $table->string('seller_address')->nullable()->after('seller_phone');

            $table->string('jenis_barang')->nullable()->after('seller_address');
            $table->string('jenis_objek')->nullable()->after('jenis_barang');

            $table->string('bukti_kepemilikan')->nullable()->after('jenis_objek');
            $table->string('bukti_kepemilikan_no')->nullable()->after('bukti_kepemilikan');
            $table->date('bukti_kepemilikan_tgl')->nullable()->after('bukti_kepemilikan_no');

            $table->decimal('luas', 12, 2)->nullable()->after('bukti_kepemilikan_tgl');

            // The full first-barang or multi-barang structure, kept as-is so
            // we never lose anything the upstream sends.
            $table->json('barangs')->nullable()->after('luas');
            $table->json('attachments')->nullable()->after('barangs');

            $table->index('lot_lelang_id');
            $table->index('unit_kerja_id');
        });
    }

    public function down(): void
    {
        Schema::table('auctions', function (Blueprint $table) {
            $table->dropIndex(['lot_lelang_id']);
            $table->dropIndex(['unit_kerja_id']);
            $table->dropColumn([
                'lot_lelang_id', 'unit_kerja_id',
                'kode_lot',
                'seller_name', 'seller_phone', 'seller_address',
                'jenis_barang', 'jenis_objek',
                'bukti_kepemilikan', 'bukti_kepemilikan_no', 'bukti_kepemilikan_tgl',
                'luas', 'barangs', 'attachments',
            ]);
        });
    }
};
