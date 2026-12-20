<x-filament-panels::page>
    @php($monitor = $this->monitorData())
    <section>
        <p>Status: <strong>{{ $monitor['enabled'] ? 'Aktif' : 'Nonaktif (belum cutover)' }}</strong></p>
        <p>Cutover: {{ $monitor['starts_at'] ?: 'Belum ditetapkan' }}</p>
        <p>Tick terakhir (UTC): {{ $monitor['heartbeat']['last_tick_utc'] ?? 'Belum ada bukti scheduler berjalan' }}</p>
        <p>Issue tetap dibuat di repo asal. Lihat error di bawah; status aktif bukan bukti semua task berhasil.</p>
    </section>
    <section>
        <h2>Creator issue Marketplace — jeda pengguna (hanya baca)</h2>
        @foreach($monitor['owner_paused_marketplace_creators'] as $creator)
            <p>{{ $creator['id'] }}: {{ $creator['enabled'] ? 'Aktif' : 'Dijeda sementara' }}.</p>
            @if($creator['reason'])<p>{{ $creator['reason'] }}</p>@endif
        @endforeach
        <p>Jeda ini hanya berlaku pada creator posting/cleanup Marketplace Lelang dan posting mingguan produk non-properti di atas. Creator properti reguler, sinkronisasi data lelang, ledger/history dan listing Facebook tidak diubah. Resume memerlukan instruksi baru pengguna.</p>
    </section>
    @if($rumah = $monitor['rumah123_maintenance'])
        <section>
            <h2>Pemeliharaan Rumah123 terpadu — Senin 00:00 WITA</h2>
            <p>Versi: rumah123-maintenance-v1 / rumah123-title-price-v2. Task: {{ $rumah['task_id'] }}.</p>
            <p>Catalog: {{ $rumah['enabled'] ? 'Aktif' : 'Nonaktif' }}; mulai UTC: {{ $rumah['starts_at'] }}.</p>
            <p>Template SHA-256: <code>{{ $rumah['template_sha256'] }}</code></p>
            <p>Perubahan judul/harga website dari baseline tersimpan + cek masa tayang: Perpanjang Otomatis untuk sumber masih Published, atau bulk Tayangkan hanya exact Tunda eligible. Histori diterima apa adanya; tidak audit ulang media atau klaim lama. Lanjut issue existing, bukan duplikat. Preview tidak melakukan perubahan iklan.</p>
            <p>Generator: {{ $rumah['generation_decision']['version'] }} — {{ $rumah['generation_decision']['create_task'] ? 'Ada perubahan atau perlu cek renewal: buat task / lanjut issue existing' : 'Dilewati: tidak ada perubahan judul/harga atau renewal setelah coverage terbaru; tidak membuat issue atau komentar mingguan' }}. Pending judul/harga: {{ $rumah['generation_decision']['pending_update_count'] }}; pending renewal: {{ $rumah['generation_decision']['renewal']['pending_count'] }}; cek dashboard: {{ $rumah['generation_decision']['renewal']['dashboard_check_required'] ? 'perlu' : 'sudah terverifikasi' }}.</p>
            @foreach($rumah['superseded_tasks'] as $old)
                <p>Generator lama {{ $old['id'] }}: {{ $old['enabled'] ? 'Aktif — konflik, periksa' : 'Nonaktif (digabung)' }}.</p>
            @endforeach
            <details>
                <summary>Preview Rumah123 — tanpa dispatch: {{ $rumah['preview_title'] }}</summary>
                <pre style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $rumah['preview_body'] }}</pre>
            </details>
        </section>
    @endif
    @if($maintenance = $monitor['marketplace_maintenance'])
        <section>
            <h2>Pemeliharaan Marketplace terpadu — Senin 09:00 WITA</h2>
            <p>Versi: marketplace-maintenance-v1. Task: {{ $maintenance['task_id'] }}.</p>
            <p>Catalog: {{ $maintenance['enabled'] ? 'Aktif' : 'Nonaktif' }}; mulai UTC: {{ $maintenance['starts_at'] }}.</p>
            <p>Occurrence terakhir yang due: {{ $maintenance['latest_due'] ?? 'Belum due; tidak membuat issue historis' }}.</p>
            <p>Template SHA-256: <code>{{ $maintenance['template_sha256'] }}</code></p>
            <p>Satu issue terbuka; occurrence berikutnya menambah komentar/checkpoint, bukan issue baru. Preview bukan bukti issue dibuat atau tindakan Facebook selesai.</p>
            @foreach($maintenance['superseded_tasks'] as $old)
                <p>Generator lama {{ $old['id'] }}:
                    @if(!$maintenance['enabled'] && $old['enabled'] && $old['id'] === \App\Services\RecurringIssues\MarketplaceRenewalQueue::TASK)
                        Aktif sebagai renewal-only terpisah (keputusan owner 16 November 2026).
                    @else
                        {{ $old['enabled'] ? 'Aktif — konflik, periksa' : 'Nonaktif (digabung)' }}.
                    @endif
                </p>
            @endforeach
            <details>
                <summary>Preview pemeliharaan — tanpa dispatch: {{ $maintenance['preview_title'] }}</summary>
                <pre style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $maintenance['preview_body'] }}</pre>
            </details>
        </section>
    @endif
    @if($renewal = $monitor['marketplace_renewals'])
        <section>
            <h2>Renew listing Marketplace — Senin 09:00 WITA</h2>
            <p>Versi: marketplace-renewals-dashboard-v2. Task: {{ $renewal['task_id'] }}.</p>
            <p>Catalog: {{ $renewal['enabled'] ? 'Aktif' : 'Nonaktif' }}; mulai UTC: {{ $renewal['starts_at'] }}.</p>
            <p>Occurrence terakhir yang due: {{ $renewal['latest_due'] ?? 'Belum due; tidak membuat issue historis' }}.</p>
            <p>Template SHA-256: <code>{{ $renewal['template_sha256'] }}</code></p>
            <p>Preview bukan bukti issue dibuat atau listing direnew. Cocokkan execution/issue aktual di bawah.</p>
            <p>{{ \App\Support\RuntimePolicy::text('texts.setting_0310') }}</p>
            <p>Generator: {{ $renewal['generation_decision']['create_task'] ? 'Perlu cek/renew; lanjut issue terbuka, jangan duplikat' : 'Dilewati: ketiga queue terverifikasi 0; tidak membuat issue/komentar' }}. {{ $renewal['generation_decision']['reason'] }}</p>
            <p>Web tidak membaca Facebook otomatis. Receipt harus berasal dari observasi asli setelah occurrence dan ≤24 jam; data lama/belum ada memerlukan cek mingguan, bukan dianggap nol.</p>
            <pre id="renewal-queue-receipt" style="white-space:pre-wrap;overflow-wrap:anywhere">{{ json_encode($renewal['generation_decision']['queue_check'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
            <label for="renewal-queue-json">Receipt dashboard tiga profil (JSON; tanpa credentials)</label>
            <textarea id="renewal-queue-json" wire:model="renewalQueueJson" rows="5" style="width:100%"></textarea>
            @error('renewalQueueJson')<p role="alert">{{ $message }}</p>@enderror
            <x-filament::button id="save-renewal-queue" wire:click="saveRenewalQueue" type="button">Simpan receipt queue terverifikasi</x-filament::button>
            <details>
                <summary>Preview renewal — tanpa dispatch: {{ $renewal['preview_title'] }}</summary>
                <pre style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $renewal['preview_body'] }}</pre>
            </details>
        </section>
    @endif
    @if($seratus = $monitor['seratus_marketplace_renewals'])
        <section>
            <h2>Renew Seratus Art — Kamis 09:00 WITA</h2>
            <p>Task: {{ $seratus['task_id'] }}. Catalog: {{ $seratus['enabled'] ? 'Aktif' : 'Nonaktif' }}. Template SHA-256: <code>{{ $seratus['template_sha256'] }}</code></p>
            <p>Chrome Seratus / Facebook Itihasa. Renewal saja sampai dashboard direload menunjukkan 0. Receipt terpisah dari tiga akun Property; tanpa audit stok/konten atau tindakan Facebook otomatis.</p>
            <p>Generator: {{ $seratus['generation_decision']['reason'] }}</p>
            <p>Receipt asli setelah occurrence dan ≤24 jam. seller_id: https://www.facebook.com/tiasa.lapendos/ (URL identitas; bukan ID numerik).</p>
            <pre id="seratus-renewal-queue-receipt" style="white-space:pre-wrap;overflow-wrap:anywhere">{{ json_encode($seratus['generation_decision']['queue_check'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
            <label for="seratus-renewal-queue-json">Receipt dashboard Itihasa (JSON; tanpa credentials)</label>
            <textarea id="seratus-renewal-queue-json" wire:model="seratusRenewalQueueJson" rows="5" style="width:100%"></textarea>
            @error('seratusRenewalQueueJson')<p role="alert">{{ $message }}</p>@enderror
            <x-filament::button id="save-seratus-renewal-queue" wire:click="saveSeratusRenewalQueue" type="button">Simpan receipt Seratus</x-filament::button>
            <details>
                <summary>Preview tanpa dispatch: {{ $seratus['preview_title'] }}</summary>
                <pre style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $seratus['preview_body'] }}</pre>
            </details>
        </section>
    @endif
    <section>
        <h2>Marketplace properti reguler — kapasitas dan varian</h2>
        <p>Tidak ada batas upload harian internal per profil; jumlah submit hari ini hanya histori, bukan allowance. Maksimal 3 listing pernah published/submitted atau reservasi per properti per profil lintas seluruh history; Sold/out-of-stock/deleted tidak membuka slot keempat. Periksa inventory live, semua histori, skips/holds dan pembatasan Facebook sebelum submit. Kode publik tetap di akhir judul, misalnya [K7M-A]. Nol kandidat aman bukan bukti publikasi berhasil.</p>
        <details>
            <summary>Versi planner terpasang (SHA-256; hanya baca, bukan dispatch/publikasi)</summary>
            @foreach($monitor['marketplace_policy_files'] as $path => $sha)
                <p><code>{{ $path }}</code>: <code>{{ $sha }}</code></p>
            @endforeach
        </details>
        <p>Laporan planner: {{ $monitor['marketplace_report']['date'] ?? 'Belum ada inventaris terverifikasi' }}.</p>
        @foreach($monitor['marketplace_report']['profiles'] ?? [] as $profile)
            <details>
                <summary>{{ $profile['account'] }}: {{ $profile['planned_count'] ?? 0 }} kandidat aman; {{ count($profile['blocked']) }} alasan penahanan</summary>
                <ul>
                    @foreach($profile['blocked'] as $blocked)
                        <li>{{ isset($blocked['property_id']) ? '#'.$blocked['property_id'].': ' : '' }}{{ $blocked['reason'] }}</li>
                    @endforeach
                </ul>
            </details>
        @endforeach
    </section>
    <section>
        <h2>Register audit dan resume listing</h2>
        <p>Versi: {{ $monitor['execution_context_version'] }}. Bukti historis bukan approval atau inventaris posting siap. Source/kode tidak menggantikan exact seller/item/ad/lot.</p>
        <p>Impor hanya audit owner terverifikasi pada ledger properti reguler. Assignment/history, varian/cover lama dan catatan lain dipertahankan; timestamp tidak disegarkan otomatis.</p>
        <label for="audit-import-json">Audit owner (JSON, maksimum 5 MB)</label>
        <textarea id="audit-import-json" wire:model="auditImportJson" rows="5" style="width:100%"></textarea>
        @error('auditImportJson')<p role="alert">{{ $message }}</p>@enderror
        <x-filament::button id="audit-import-preview" wire:click="previewAuditImport" type="button">Preview audit (tanpa simpan)</x-filament::button>
        <x-filament::button wire:click="importAudit" wire:confirm="Impor audit terverifikasi tanpa mengubah assignment/history?" type="button">Impor audit terverifikasi</x-filament::button>
        @if($this->auditPreview)
            <pre style="white-space:pre-wrap">{{ json_encode($this->auditPreview, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
        @endif
    </section>
    <form wire:submit="saveLedger">
        <p>Editor: {{ \App\Services\RecurringIssues\MarketplaceLedgerEditor::VERSION }}. Ledger di atas 256 KiB tidak dimuat ke textarea/snapshot browser. Gunakan file privat untuk preview + Save terpisah, dengan version/lock guard, backup dan receipt hasil baca balik.</p>
        <p>Storage: {{ \App\Services\RecurringIssues\RecurringStateStorage::VERSION }}; bounded writes: {{ config('recurring_issues.chunk_storage_writes') ? 'Aktif' : 'Belum diaktifkan (reader kompatibel)' }}. Status ini bukan bukti save atau approval.</p>
        <p><a id="ledger-file-editor" href="{{ route('marketplace-ledger-import', ['ledger' => $this->data['ledger_key'] ?? 'marketplace-properties']) }}">Buka editor file ledger besar (privat)</a></p>
        <pre style="white-space:pre-wrap;overflow-wrap:anywhere">{{ json_encode($this->ledgerSummary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
        <p>Unduhan hanya baca untuk audit penuh; tidak menyimpan ledger atau menyimpulkan approval.</p>
        <p>
            <a href="{{ route('marketplace-ledger-export', ['ledger' => 'marketplace-properties']) }}">Unduh snapshot ledger properti (JSON privat)</a>
            · <a href="{{ route('marketplace-ledger-export', ['ledger' => 'marketplace-lelang']) }}">Unduh snapshot ledger lelang (JSON privat)</a>
        </p>
        {{ $this->form }}
        <div style="margin-top: 1rem">
            @unless($this->largeLedger)<x-filament::button type="submit">Simpan ledger</x-filament::button>@endunless
        </div>
    </form>
    <div style="overflow-x: auto">
        <table style="width:100%;text-align:left">
            <thead><tr><th>ID</th><th>Task / scope</th><th>Due UTC</th><th>Status</th><th>Issue / error</th></tr></thead>
            <tbody>
            @foreach($monitor['runs'] as $run)
                <tr>
                    <td>{{ $run->id }}</td>
                    <td>{{ $run->task_id }} / {{ $run->scope }}</td>
                    <td>{{ $run->occurrence_at->toIso8601String() }}</td>
                    <td>{{ $run->status }} ({{ $run->attempts }})</td>
                    <td>
                        @if($run->issue_url)<a href="{{ $run->issue_url }}" target="_blank" rel="noopener noreferrer">{{ $run->issue_url }}</a>@endif
                        {{ $run->last_error }}
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <section>
        <h2>Laporan penyelesaian issue — pemeriksaan web setiap jam</h2>
        <p>Status: {{ $monitor['completion_enabled'] ? 'Aktif' : 'Nonaktif' }}. Mulai: {{ $monitor['completion_guard']['starts_at'] ?? 'Menunggu tick pertama; tidak memeriksa issue historis' }}</p>
        <p>Tick terakhir (UTC): {{ $monitor['completion_guard']['last_tick_utc'] ?? 'Belum ada' }}. Hasil: {{ $monitor['completion_guard']['last_result']['status'] ?? 'Belum ada' }}. API calls: {{ $monitor['completion_guard']['last_result']['api_calls'] ?? 0 }}</p>
        <p>{{ $monitor['completion_guard']['last_result']['last_error'] ?? '' }}</p>
        <div style="overflow-x:auto">
            <table style="width:100%;text-align:left">
                <thead><tr><th>Issue</th><th>Closed UTC</th><th>Status</th><th>Error</th></tr></thead>
                <tbody>
                @foreach($monitor['completion_checks'] as $check)
                    <tr>
                        <td><a href="{{ \App\Support\RuntimePolicy::text('texts.setting_0459') }}/issues/{{ $check->issue_number }}" target="_blank" rel="noopener noreferrer">#{{ $check->issue_number }}</a></td>
                        <td>{{ $check->closed_at->toIso8601String() }}</td>
                        <td>{{ $check->status }} ({{ $check->attempts }})</td>
                        <td>{{ $check->last_error }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
    <section>
        <h2>Operasi issue organisasi</h2>
        <p>Status: {{ $monitor['issue_operations_enabled'] ? 'Diaktifkan; ownership tetap diperiksa sebelum write' : 'Nonaktif — belum cutover' }}</p>
        @foreach($monitor['issue_operations'] as $operation)
            <p>{{ $operation['key'] }}: {{ $operation['payload']['status'] ?? 'belum berjalan' }}.
                Selesai UTC: {{ $operation['payload']['completed_at'] ?? 'belum ada' }}.
                API calls: {{ $operation['payload']['requests'] ?? 0 }}.
                {{ $operation['payload']['error'] ?? '' }}
            </p>
        @endforeach
    </section>
    <section>
        <h2>Arsip issue sebelum rekonsiliasi web</h2>
        <p>Arsip ini bukan instruksi posting yang masih berlaku. Gunakan untuk memulihkan catatan/progres inline yang tidak dapat digabung otomatis.</p>
        @foreach($monitor['body_backups'] as $backup)
            <details>
                <summary>{{ $backup->key }}</summary>
                <pre style="white-space:pre-wrap">{{ $backup->payload['body'] }}</pre>
            </details>
        @endforeach
    </section>
</x-filament-panels::page>
