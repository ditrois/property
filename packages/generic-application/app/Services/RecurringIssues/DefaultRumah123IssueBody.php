<?php

namespace App\Services\RecurringIssues;

use App\Models\Property;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
final class DefaultRumah123IssueBody implements \App\Contracts\Rumah123IssueBody
{
    public function build(\Illuminate\Support\Collection $properties, array $files, \DateTimeInterface $expiresAt): string
    {
        $lines = [];
        $lines[] = '## ZIP siap diunggah';
        $lines[] = '';
        foreach ($files as $f) {
            $mb = number_format($f['bytes'] / 1024 / 1024, 2);
            $lines[] = "- [`{$f['filename']}`]({$f['url']}) — {$mb} MB · {$f['properties']} properti";
        }
        $lines[] = '';
        $expiresAtUtc = Carbon::instance($expiresAt)->utc();
        $lines[] = '> Tautan unduhan kedaluwarsa **' . $expiresAtUtc->format('Y-m-d H:i') . ' UTC** (~7 hari).';
        $lines[] = '';
        $lines[] = '## Properti yang diekspor';
        $lines[] = '';
        foreach ($properties as $p) {
            $url = route('properties.show', $p);
            $lines[] = "- [#{$p->id} {$p->title}]({$url}) — " . $this->publicPropertySummary($p);
        }
        $lines[] = '';
        $lines[] = '<!-- rumah123-one-go-runbook:v1 -->';
        $lines[] = '<!-- rumah123-upload-outbox-v1 -->';
        $lines[] = '<!-- ' . Rumah123UploadGuidance::VERSION . ' -->';
        $lines[] = 'Ekspor ulang untuk exact property ID + agent ID memakai issue yang sama; baca komentar ekspor terbaru dan riwayat upload sebelum tindakan. Outbox menyimpan intent sebelum POST; timeout/hasil tidak pasti harus direkonsiliasi melalui marker, tidak boleh membuat issue pengganti atau mengulang upload. Issue tertutup tidak dibuka ulang otomatis.';
        $lines[] = '## Otorisasi dan batas tugas';
        $lines[] = '';
        $lines[] = 'Issue ini mengotorisasi unggah hanya untuk ' . $properties->count() . ' properti dan ' . count($files) . ' ZIP yang tercantum di atas, pengaturan Perpanjang Otomatis Masa Tayang pada exact ad terkait, serta pembaruan hanya pada penanda "Sudah Diposting di Rumah123" untuk ID tersebut.';
        $lines[] = 'Tidak perlu meminta konfirmasi rutin; selesaikan seluruh langkah dalam satu kali jalan.';
        $accountName = trim((string) config('rumah123.portal_account_name'));
        $accountId = trim((string) config('rumah123.portal_account_id'));
        $expectedAccount = $accountName !== '' && $accountId !== '' ? "{$accountName} (ID {$accountId})" : 'akun yang dikonfigurasi untuk Devi Property';
        $lines[] = "Akun Rumah123 target yang wajib cocok di UI: {$expectedAccount}.";
        $lines[] = 'Jangan mengunggah properti lain, mengubah konten/menghapus listing lama atau mengubah field properti selain penanda tersebut. Pengecualian hanya setting perpanjang otomatis exact ad yang terverifikasi terkait properti dalam issue ini, bukan semua listing akun.';
        $lines[] = 'File ekspor menetapkan Premier/Featured = No; jangan mengaktifkan atau membeli add-on berbayar.';
        $lines[] = \App\Support\RuntimePolicy::text('extension.texts.T_7fa4354b45bca88335ae0628');
        $lines[] = '';
        $lines[] = '## Runbook satu kali';
        $lines[] = '';
        $lines[] = '1. Gunakan exact ZIP di issue; validasi read-only bahwa arsip terbaca, skema/kolom Status sesuai template Rumah123 saat ini, fakta properti/foto autentik benar dan add-on off. Jangan mengubah isi. Jika kedaluwarsa/gagal skema/source berubah, gunakan Unduh ZIP Rumah123 resmi untuk exact properti setelah guard sumber lolos; jangan ulang ZIP gagal atau buat issue pengganti.';
        $lines[] = '2. Buka [Mass Upload Rumah123](https://www.rumah123.com/customer/v3/mass-upload/) pada sesi/Chrome yang dipetakan. Pastikan nama dan ID agen sama dengan target di atas; jika tidak cocok atau login terhalang, jangan unggah dan catat dependency.';
        $lines[] = '3. Periksa riwayat untuk filename yang sama sebelum mencoba ulang. Unggah setiap ZIP paling banyak sekali; jika hasil sebelumnya belum pasti, baca ulang riwayat/detail terlebih dahulu dan jangan mengulang berdasarkan timeout saja.';
        $lines[] = '   Baca Inventaris Rumah123 di Admin dan tab Rumah123 spreadsheet berdasarkan exact agent ID + ad ID + upload batch. Sesudah hasil terverifikasi, rekonsiliasi kedua register dan baca balik hash/row. Pertahankan history/pengecualian; mapping historis atau marker bukan bukti Tayang. Runbook: docs/recurring-issues/rumah123-register.md. Jangan mengubah tab Facebook.';
        $lines[] = '4. Buka detail setiap batch dan cocokkan judul, lokasi, harga, dan jumlah listing dengan daftar serta tautan publik properti di atas. Hanya status **Tayang** yang dihitung berhasil. Jangan membuat duplikat; jika listing yang sama sudah Tayang, verifikasi kecocokannya lalu lewati unggah ulang. Untuk status Tunda/Gagal atau data yang berbeda, jangan tandai sebagai selesai.';
        $lines[] = '   Cocokkan juga seluruh foto editor/publik dengan arsip tervalidasi: Tayang tidak membuktikan semua foto terimpor. Ekspor baru menormalkan hanya ekstensi nama foto/cover ke huruf kecil, tanpa mengubah byte atau sumber. Jika foto terlewat, pertahankan batch/ZIP asli dan exact ad ID; gunakan alur foto resmi pada iklan yang sama hanya untuk foto autentik properti ini yang terbukti hilang, jangan unggah ulang ZIP atau membuat listing pengganti. Verifikasi jumlah dan setiap foto tersimpan sebelum selesai. Lihat docs/rumah123-mass-upload-schema.md.';
        $lines[] = '5. **Wajib perpanjang otomatis setelah upload/posting:** ' . Rumah123UploadGuidance::AUTO_EXTENSION;
        $lines[] = '6. Di Devi Property → Properties, buka hanya ID yang tercantum dan centang **"Sudah Diposting di Rumah123"** untuk listing yang terverifikasi Tayang atau sudah Tayang dengan kecocokan persis. Jangan ubah field lain; simpan, muat ulang, lalu baca ulang penandanya. Marker ini hanya bukti posting, bukan bukti setting perpanjang otomatis; jika setting masih pending, catat terpisah dan jangan tutup issue.';
        $lines[] = '7. Catat jumlah ZIP, exact agent/ad/batch, listing Tayang/Tunda/Gagal, public readback, ID yang penandanya terverifikasi, dan receipt perpanjang otomatis. Jangan menutup issue sebelum seluruh properti terverifikasi Tayang, iklan publik/marker tersimpan serta Perpanjang Otomatis ON setelah reload/reopen dan bukti register tersimpan/readback. Kontrol pending/hold/biaya baru berarti issue tetap terbuka, bukan upload pengganti. ZIP/Status Tayang tidak otomatis mengaktifkan setting portal.';
        $lines[] = '';
        $lines[] = '<sub>Issue ini dibuat otomatis oleh aplikasi Devi Property.</sub>';
        return app(ListingExecutionContext::class)->append(['id' => 'property.rumah123-upload'], CarbonImmutable::now('UTC'), implode("\n", $lines));
    }
    protected function publicPropertySummary(Property $property): string
    {
        $details = [$property->type ?? 'tipe tidak tercantum'];
        if ($property->category?->full_path) {
            $details[] = 'Kategori: ' . $property->category->full_path;
        }
        $details[] = 'Lokasi: ' . ($property->location?->full_path ?? 'tanpa lokasi');
        if ($property->luas_tanah !== null) {
            $details[] = 'Luas tanah: ' . $this->formatArea($property->luas_tanah) . ' m²';
        }
        if ((float) ($property->luas_bangunan ?? 0) > 0) {
            $details[] = 'Luas bangunan: ' . $this->formatArea($property->luas_bangunan) . ' m²';
        }
        $totalPrice = $property->harga_global ?? $property->harga_jual;
        if ($totalPrice !== null) {
            $details[] = 'Harga total: Rp ' . number_format((float) $totalPrice, 0, ',', '.');
        }
        if ($property->harga_per === Property::HARGAPER_ARE && $property->harga_jual !== null) {
            $details[] = 'Harga Rumah123: Rp ' . number_format((float) $property->harga_jual, 0, ',', '.') . ' /are';
        }
        return implode('; ', $details);
    }
    protected function formatArea(float|int|string $value): string
    {
        $formatted = number_format((float) $value, 2, ',', '.');
        return rtrim(rtrim($formatted, '0'), ',');
    }
}
