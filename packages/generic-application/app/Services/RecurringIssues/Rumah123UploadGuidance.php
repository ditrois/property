<?php

namespace App\Services\RecurringIssues;

/** Operator checklist only: exporting a ZIP never changes a portal setting. */
final class Rumah123UploadGuidance
{
    public const VERSION = 'rumah123-upload-auto-extension-v1';

    public const SHORT = 'Setelah Tayang dan iklan publik terverifikasi, aktifkan Perpanjang Otomatis Masa Tayang pada exact ad, reload/reopen hingga ON, lalu simpan bukti di Inventaris Rumah123. Bukan SUNDUL/Boost atau add-on berbayar.';

    public const AUTO_EXTENSION = 'Untuk setiap exact ad yang baru diunggah ATAU sudah Tayang dan dipakai ulang, cek ulang sumber masih Published, exact agent/ad/batch dan tidak ada renewal hold. Buka Iklan Tayang → tanggal Tayang / Masa Tayang Iklan → Perpanjang Otomatis Masa Tayang. Jika OFF, aktifkan sekali; jika sudah ON, jangan toggle ulang. Muat ulang halaman owner dan buka kembali panel exact ad; hanya switch ON yang terbaca kembali dihitung terverifikasi. Ini menjadwalkan perpanjangan 90 hari setelah akhir masa tayang, bukan renew langsung, jaminan Tayang selamanya atau sinkronisasi status Ditrois. Catat renewal_result action=auto_extension, auto_extension_enabled=true, source_hash current, verified_at aktual, owner_url dan owner_readback melalui Preview → Save guard → reload/readback Inventaris Rumah123; pertahankan history dan update hanya row Rumah123 yang berubah. Jangan mengaktifkan SUNDUL/Auto Sundul/Boost/Premier/Featured, membeli kredit, mengubah konten/foto/harga, menerbitkan Tunda/Sold/Cancel/draft/unmatched atau mengulang upload. Kontrol tidak tersedia/disabled, biaya baru, challenge atau hasil tidak pasti: catat exact dependency dan biarkan langkah ini pending; jangan memalsukan receipt, menghapus hold atau repost.';

    public static function manifest(): array
    {
        return [
            'version' => self::VERSION,
            'required_after_verified_tayang' => true,
            'native_control' => 'Perpanjang Otomatis Masa Tayang',
            'requires_reload_and_switch_on_readback' => true,
            'receipt' => 'renewal_result.action=auto_extension',
            'no_paid_addons' => true,
            'no_external_writer' => true,
            'guidance' => self::AUTO_EXTENSION,
        ];
    }
}
