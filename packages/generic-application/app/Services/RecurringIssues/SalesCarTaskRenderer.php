<?php

namespace App\Services\RecurringIssues;

use App\Services\SalesCars\CarInventory;
use Carbon\CarbonImmutable;
class SalesCarTaskRenderer
{
    public const TASK = 'sales-mobil.willy-facebook-sync';
    public function render(array $task, CarbonImmutable $due): array
    {
        $work = app(CarInventory::class)->work();
        $queue = $work['actions'];
        $link = url('/dashboard/inventaris-mobil');
        $body = "Inventaris dan antrean live: {$link}\n\n";
        $body .= \App\Support\RuntimePolicy::text('extension.texts.T_c2b61ba3bbc4a34768eeed56');
        $body .= "| Offer ID dealer | Mobil | Profil / seller | Aksi | Referensi Facebook |\n|---|---|---|---|---|\n";
        $displayed = 0;
        foreach ($queue as $row) {
            $title = htmlspecialchars(str_replace(['|', "\n", "\r", '[', ']', '`'], ' ', $row['title']), ENT_QUOTES, 'UTF-8');
            $refs = implode(' ', array_filter(array_column($row['listings'], 'url'))) ?: 'Belum ada; periksa semua status pemilik sebelum reservasi';
            $line = "| [{$row['source_id']}]({$row['source_url']}) | {$title} | {$row['profile']} ({$row['seller_id']}) | {$row['action']} | {$refs} |\n";
            if (mb_strlen($body . $line) > 40000) {
                break;
            }
            $body .= $line;
            $displayed++;
        }
        $body .= "\nDitampilkan {$displayed} dari " . count($queue) . " aksi; seluruh antrean, mapping dan history tetap tersedia di Admin (tidak dipotong/dihapus dari database).\n";
        $body .= "\nAntrean dapat berubah; buka web untuk before/after, detail cash/kredit/DP/angsuran/tenor, foto asli, versi/hash dan hold terbaru. Jangan gunakan tabel issue yang sudah stale sebagai otorisasi.\n\n";
        $body .= "- [ ] New: verifikasi identitas dan semua offer lama, reservasi sekali di web SEBELUM submit, posting hanya slot kosong. Pending/rejected/unknown/reserved tidak boleh diposting ulang.\n";
        $body .= "- [ ] Updated: koreksi hanya detail yang berubah pada offer yang sama; simpan history, foto/kontak/lokasi yang tidak berubah. Jangan sebut DP/angsuran/harga kredit sebagai harga cash.\n";
        $body .= "- [ ] Sold/unavailable: wajib bukti dealer eksplisit; missing/404/timeout BUKAN Sold. Return-to-stock pakai offer yang sama, bukan replacement.\n";
        $body .= "- [ ] Setelah tindakan, verifikasi status pemilik dan buyer independen. Catat URL, waktu UTC, bukti, snapshot/version/hash dan baca ulang hasil simpan pada web. Attempt bukan success; review bukan active.\n";
        $body .= "- [ ] Pertahankan semua history, skips dan holds. Tidak ada groups, paid promotion atau penghapusan. Generator ini tidak memposting Facebook.\n";
        $body .= "- [ ] Re-audit antrean live; tutup hanya bila semua actionable work selesai, dengan laporan `Selesai:` (bukti/URL/hasil simpan) dan `Tindak lanjut:` (hold yang belum selesai). Gunakan issue terbuka yang sama; jangan duplikasi.\n";
        return [['scope' => \App\Support\RuntimePolicy::text('extension.texts.T_6e3d328642f2227967f78df1'), 'title' => 'Sinkronisasi mobil Willy Mobilindo — ' . $due->setTimezone('Asia/Makassar')->toDateString(), 'body' => $body, 'labels' => ['AI task'], 'assignees' => [\App\Support\RuntimePolicy::text('extension.texts.T_6e3d328642f2227967f78df1')], 'guard' => ['title_prefix' => 'Sinkronisasi mobil Willy Mobilindo — '], 'queue_hash' => app(CarInventory::class)->hash($queue), 'skip_reason' => $queue === [] ? 'No actionable car work; inspect inventory holds/dealer #1 without creating an empty issue.' : null]];
    }
}
