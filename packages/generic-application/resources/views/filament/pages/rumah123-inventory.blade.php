<x-filament-panels::page>
    @php($inventory = $this->inventory())
    @php($changes = app(\App\Services\RecurringIssues\Rumah123Register::class)->reviewWorklist($inventory))
    @php($renewals = app(\App\Services\RecurringIssues\Rumah123Renewal::class)->worklist($inventory))
    <p>Guard bukti: {{ $inventory['evidence_guard'] }} · {{ $changes['transaction_type_guard'] }} · {{ $changes['price_readback_guard'] }}. Renewal hold exact ad disimpan dengan histori; field kosong/hilang tidak melepaskannya. Readback judul/harga harus setelah perubahan sumber terkait. Harga owner/public harus ekuivalen dengan sumber (jumlah, unit, periode sewa); format ambigu tetap hold. Jenis jual/sewa ikut antrean; checkpoint kompatibilitas bukan verifikasi iklan.</p>
    <section>
        <p>Upload baru — {{ \App\Services\RecurringIssues\Rumah123UploadGuidance::VERSION }}: {{ \App\Services\RecurringIssues\Rumah123UploadGuidance::SHORT }}</p>
        <h2>Masa tayang / reaktivasi — {{ $renewals['version'] }} · {{ $renewals['reactivation_guard'] }} · {{ $renewals['receipt_guard'] }}</h2>
        <p>Bukti reaktivasi wajib mengikuti observasi inactive terakhir; receipt siklus lama tidak dapat dipakai ulang. Save register memakai transaksi + intended-hash readback; input tetap tersedia jika save tidak terkonfirmasi.</p>
        <p>{{ $renewals['pending_count'] }} exact ad perlu cek kontrol live. {{ json_encode($renewals['counts']) }}.</p>
        <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0391') }}</p>
        @foreach($renewals['listings'] as $renewal)
            <details><summary>{{ $renewal['key'] }} · #{{ $renewal['property_id'] }} · {{ $renewal['queue'] }}</summary>
                <pre style="white-space:pre-wrap">{{ json_encode($renewal, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
            </details>
        @endforeach
    </section>
    <section>
        <h2>Outbox unggah — {{ \App\Services\RecurringIssues\Rumah123UploadOutbox::KEY }}</h2>
        @php($outbox = app(\App\Services\RecurringIssues\Rumah123UploadOutbox::class)->summary())
        <p>{{ $outbox['source_guard'] }}. {{ $outbox['bindings'] }} binding property/agent; {{ json_encode($outbox['counts']) }}. Regenerasi ZIP memakai komentar issue yang sama; POST tidak pasti direkonsiliasi, tidak diulang. Histori issue tertutup tetap, tidak reopen otomatis. Tampilan ini read-only; tidak membuat ekspor/issue.</p>
        @if($outbox['unconfirmed'])<pre style="white-space:pre-wrap">{{ json_encode($outbox['unconfirmed'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>@endif
    </section>
    <section>
        <h2>Perubahan judul / harga saja — {{ $changes['version'] }}</h2>
        <p>{{ $changes['actionable_count'] }} iklan perlu update. {{ $changes['counts']['unchanged'] ?? 0 }} tidak berubah: jangan buka atau audit ulang. Foto, ukuran, klaim, status dan pengecualian lama tetap.</p>
        <p>Baseline historis adalah penerimaan owner apa adanya, bukan verifikasi fakta/approval baru. Tombol berikut hanya mengisi baseline yang belum ada; tidak mereset perubahan yang masih pending.</p>
        <x-filament::button type="button" wire:click="acceptHistoricalBaseline" wire:confirm="Terima iklan historis aktif yang sudah mapped apa adanya, sesuai keputusan owner 16 November 2026? Simpan judul/harga website saat ini sebagai titik awal saja; tidak mengubah iklan, status, bukti lama atau baseline existing.">Terima histori — buat baseline sekali</x-filament::button>
        <p>Antrean setup/hold: {{ json_encode($changes['counts'], JSON_UNESCAPED_UNICODE) }}. Tidak perlu audit penuh Iklan Tayang/Tunda.</p>
        @foreach($changes['listings'] as $change)
            <details>
                <summary>{{ $change['key'] }} · #{{ $change['property_id'] }} · {{ $change['queue'] }}</summary>
                <p>@if($change['source_url'])<a href="{{ $change['source_url'] }}">Sumber</a>@endif
                    @if($change['editor_url']) · <a href="{{ $change['editor_url'] }}">Edit exact ad</a>@endif
                    @if($change['public_url']) · <a href="{{ $change['public_url'] }}">Iklan publik</a>@endif</p>
                <pre style="white-space:pre-wrap">{{ json_encode($change, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
            </details>
        @endforeach
    </section>
    <section>
        <h2>Register exact agent + ad — {{ $inventory['version'] }}</h2>
        <p>SHA-256: <code>{{ $inventory['register_version'] }}</code></p>
        <p>{{ count($inventory['listings']) }} iklan historis. Bukti mapping, observasi owner, dan status sumber adalah tiga hal berbeda. Tidak ada upload, edit iklan, reaktivasi atau perubahan marker dari impor ini.</p>
        <p>Coverage: {{ json_encode($inventory['coverage'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</p>
        <p><a href="{{ route('rumah123-inventory-export') }}">Ekspor JSON privat (register, history, sumber saat ini dan hash)</a></p>
        <p><a href="{{ route('rumah123-inventory-export', ['download' => 1]) }}">Unduh snapshot register untuk rekonsiliasi Sheet</a></p>
        <p>Sheet: tab Rumah123 di spreadsheet inventaris yang sama. Rekonsiliasi memakai agent ID + ad ID dan hash di atas; bukan sinkronisasi dua arah otomatis. Jangan mengubah tab Facebook.</p>
    </section>
    <section>
        <label for="rumah123-import">Impor bukti owner (JSON, maksimum 5 MB)</label>
        <textarea id="rumah123-import" wire:model="importJson" rows="8" style="width:100%"></textarea>
        @error('importJson')<p role="alert">{{ $message }}</p>@enderror
        <x-filament::button type="button" wire:click="previewImport">Preview tanpa simpan</x-filament::button>
        <x-filament::button type="button" wire:click="saveImport" wire:confirm="Simpan bukti exact Rumah123? History dipertahankan; tidak mengubah iklan atau properti.">Simpan register</x-filament::button>
        @if($preview)<pre style="white-space:pre-wrap">{{ json_encode($preview, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>@endif
    </section>
    <div style="overflow-x:auto">
        <table style="width:100%;text-align:left">
            <thead><tr><th>Agent / ad</th><th>Judul owner</th><th>Observasi owner</th><th>Mapping historis</th><th>Sumber saat ini</th><th>Catatan</th></tr></thead>
            <tbody>
            @foreach($inventory['listings'] as $row)
                <tr>
                    <td>{{ $row['agent_id'] }} / {{ $row['ad_id'] }}</td>
                    <td>{{ $row['title'] ?? '' }}</td>
                    <td>{{ $row['status'] }} — {{ $row['observed_at'] }}</td>
                    <td>{{ $row['mapping']['property_id'] ?? 'Belum cocok' }} {{ $row['canonical_now']['code'] ?? '' }}<br>{{ $row['mapping']['verified_at'] ?? '' }}</td>
                    <td>@if($row['canonical_now'])<a href="{{ $row['canonical_now']['url'] }}">{{ $row['canonical_now']['status'] }}</a>@else Belum cocok @endif</td>
                    <td>Cek owner/public hanya sebelum/sesudah tindakan pada exact ad. {{ count($row['observations'] ?? []) }} observasi; {{ count($row['exceptions'] ?? []) }} pengecualian. Baseline: {{ $row['title_price_baseline']['kind'] ?? 'belum dibuat' }}.
                        @if(!empty($row['renewal_hold']))<br>Renewal hold: {{ $row['renewal_hold'] }}; {{ count($row['renewal_hold_history'] ?? []) }} receipt.@endif
                        @if(isset($row['renewal_result']))<br>Perpanjang otomatis: {{ $row['renewal_result']['auto_extension_enabled'] ? 'aktif' : 'tidak aktif' }}; readback {{ $row['renewal_result']['verified_at'] }}; {{ count($row['renewal_history'] ?? []) }} receipt.@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
