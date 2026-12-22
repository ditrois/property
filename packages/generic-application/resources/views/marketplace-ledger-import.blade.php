<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Impor ledger privat</title>
<style>body{font:16px system-ui;max-width:64rem;margin:2rem auto;padding:0 1rem;line-height:1.5}pre,code{overflow-wrap:anywhere;white-space:pre-wrap}section,form{border:1px solid #888;padding:1rem;margin:1rem 0}button{padding:.7rem}label{display:block;margin:1rem 0}</style></head>
<body>
<h1>Editor file ledger — {{ \App\Services\RecurringIssues\MarketplaceLedgerEditor::VERSION }}</h1>
<p><a href="/dashboard/recurring-issue-monitor">Kembali ke Scheduler Issue</a> · <a href="{{ route('marketplace-ledger-export', ['ledger' => $key]) }}">Unduh snapshot terbaru (privat, hanya baca)</a></p>
<p>Ledger: <strong>{{ $key }}</strong>. JSON atau JSON.gz, maksimum 25 MiB setelah dekompresi. Gunakan JSON.gz untuk batas upload PHP yang lebih kecil. Tidak ada JSON besar di textarea/Livewire, session atau cache. File kerja privat hanya hidup selama request dan otomatis dihapus.</p>
@if(($receipt = session('ledger_save_receipt')) && ($receipt['ledger'] ?? null) === $key)
    <section id="ledger-save-receipt" role="status">
        <h2>Save terverifikasi: {{ $receipt['status'] }}</h2>
        <p>Hash hasil DB (bukan sekadar proposal): <code>{{ $receipt['saved_sha256'] }}</code>.</p>
        <pre>{{ json_encode($receipt, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
        <p>Seluruh nilai dibaca ulang dalam transaksi. Tetap unduh snapshot independen dan cocokkan seluruh payload sebelum upsert Sheet. Ini bukan bukti approval atau tindakan Facebook. Status already_saved/unchanged tidak menulis ulang ledger/history.</p>
        @if($current && $current['sha256'] !== $receipt['saved_sha256'])
            <p role="alert">Ledger sudah berubah setelah receipt ini. Gunakan snapshot terbaru; jangan menimpa progres baru atau menganggap receipt lama sebagai hash saat ini.</p>
        @endif
    </section>
@endif
@foreach($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
@isset($archiveReference)
<section><h2>Preview arsip receipt — belum disimpan</h2>
<p>{{ $archiveReference['receipts'] }} receipt dan {{ $archiveReference['deltas'] }} delta dipindahkan utuh ke arsip privat immutable, {{ $archiveReference['bytes'] }} byte. Tidak ada history dihapus, timestamp disegarkan, offer/assignment/skip diubah atau batas 25 MiB dinaikkan.</p>
<p>SHA-256 arsip: <code>{{ $archiveReference['sha256'] }}</code>. Payload aktif sesudah arsip: {{ $archiveProposed['bytes'] }} byte. Snapshot pemulihan versi lama tetap utuh.</p>
<form id="ledger-archive-form" method="POST" action="{{ route('marketplace-receipt-archive.store') }}">@csrf
<input type="hidden" name="ledger" value="{{ $key }}"><input type="hidden" name="ticket" value="{{ $archiveTicket }}">
<label><input type="checkbox" name="confirm" value="1" required> Arsipkan hanya receipt history lama; pertahankan seluruh isi dan verifikasi unduhan ledger serta arsip sesudah Save.</label>
<button type="submit">Arsipkan receipt history terverifikasi</button>
<p class="archive-progress" role="status" hidden>Mengarsipkan satu kali… Tunggu receipt; jangan kirim ulang.</p></form></section>
@endisset
@isset($proposed)
    <section><h2>Preview proposal — belum disimpan</h2>
        <p>SHA-256 file: <code>{{ $fileHash }}</code></p>
        <p>Assignment/history identik: <strong>{{ $current['assignments_sha256'] === $proposed['assignments_sha256'] ? 'Ya' : 'TIDAK — periksa setiap perubahan sebelum melanjutkan' }}</strong>.</p>
    </section>
    <form id="ledger-save-form" method="POST" action="{{ route('marketplace-ledger-import.store') }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="ledger" value="{{ $key }}"><input type="hidden" name="ticket" value="{{ $ticket }}">
        <p>Preview berlaku 20 menit. Pilih ulang file <em>yang sama persis</em>; hash file, Admin, ledger dan base version diperiksa kembali di server. File berubah → preview ulang. Tidak ada Save otomatis.</p>
        <label>File proposal yang sama <input id="ledger-confirm-file" name="ledger_file" type="file" accept=".json,.gz,application/json,application/gzip" required></label>
        <label><input type="checkbox" name="confirm" value="1" required> Saya telah membandingkan seluruh payload, history, skips dan exceptions. Simpan perubahan terverifikasi ini saja.</label>
        <button id="ledger-file-save" type="submit">Simpan file terverifikasi</button>
        <p id="ledger-save-progress" role="status" hidden>Memverifikasi dan menyimpan satu kali… Tunggu receipt; jangan kirim ulang. Jika koneksi terputus, unduh snapshot dahulu.</p>
    </form>
    <details><summary>Ringkasan proposal lengkap</summary><pre>{{ json_encode($proposed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre></details>
@endisset
@if($current)
<details><summary>Ringkasan saat ini</summary><pre>{{ json_encode($current, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre></details>
@if($key === 'marketplace-properties')
<section><h2>Receipt history privat</h2>
<p>History inline: {{ $current['receipt_history_count'] ?? 0 }} receipt, {{ $current['receipt_delta_history_count'] ?? 0 }} delta. Arsip hanya mengurangi salinan history dalam payload aktif; seluruh versi tetap dapat diunduh. Ini bukan penyelesaian tugas Facebook atau sinkronisasi Sheet.</p>
@foreach(($current['receipt_history_archives'] ?? []) as $archive)
<p><a href="{{ route('marketplace-receipt-archive.download', ['ledger' => $key, 'archive' => $archive['sha256']]) }}">Unduh arsip receipt privat {{ $loop->iteration }}</a> — {{ $archive['receipts'] }} receipt, {{ $archive['deltas'] }} delta; SHA-256 <code>{{ $archive['sha256'] }}</code></p>
@endforeach
@if(($current['receipt_history_count'] ?? 0) + ($current['receipt_delta_history_count'] ?? 0) > 0)
<form method="POST" action="{{ route('marketplace-receipt-archive.preview') }}">@csrf
<input type="hidden" name="ledger" value="{{ $key }}"><input type="hidden" name="base_sha256" value="{{ $current['sha256'] }}">
<button type="submit">Preview arsip receipt history (tanpa simpan)</button></form>
@endif
</section>
@endif
@endif
<form method="POST" action="{{ route('marketplace-ledger-import.preview') }}" enctype="multipart/form-data">
    @csrf
    <input type="hidden" name="ledger" value="{{ $key }}">
    <h2>Preview file baru (tanpa simpan)</h2>
    <p>Gunakan envelope <code>{"schema":"marketplace-ledger-edit-v1","ledger_key":"{{ $key }}","base_ledger_sha256":"hash dari snapshot terbaru","payload":{...}}</code>. Pertahankan semua history, skips dan exceptions; HTTP/absence bukan bukti status. Base berubah atau planner sibuk → rebase, bukan overwrite.</p>
    <label>File JSON/JSON.gz privat <input id="ledger-preview-file" name="ledger_file" type="file" accept=".json,.gz,application/json,application/gzip" required></label>
    <button id="ledger-file-preview" type="submit">Preview file ledger</button>
</form>
<script>
(() => {
    const archiveForm = document.getElementById('ledger-archive-form');
    if (archiveForm) {
        let archiveSubmitted = false;
        archiveForm.addEventListener('submit', event => {
            if (archiveSubmitted) { event.preventDefault(); return; }
            archiveSubmitted = true;
            archiveForm.querySelector('button[type="submit"]').disabled = true;
            archiveForm.querySelector('.archive-progress').hidden = false;
        });
        window.addEventListener('pageshow', () => { archiveSubmitted = false; archiveForm.querySelector('button[type="submit"]').disabled = false; archiveForm.querySelector('.archive-progress').hidden = true; });
    }
    const form = document.getElementById('ledger-save-form');
    if (!form) return;
    const button = document.getElementById('ledger-file-save');
    const progress = document.getElementById('ledger-save-progress');
    let submitted = false;
    form.addEventListener('submit', event => {
        if (submitted) { event.preventDefault(); return; }
        submitted = true;
        button.disabled = true;
        progress.hidden = false;
    });
    window.addEventListener('pageshow', () => { submitted = false; button.disabled = false; progress.hidden = true; });
})();
</script>
</body></html>
