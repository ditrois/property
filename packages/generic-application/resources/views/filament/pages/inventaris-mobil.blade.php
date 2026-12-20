<x-filament-panels::page>
    @php($work = $this->work())
    <div class="space-y-6">
        <x-filament::section heading="Willy Mobilindo — inventaris terpisah dari properti">
            <p>Satu listing aktif per mobil per profil (3 total). Tidak ada posting Facebook otomatis. Jadwal sumber/issue: setiap 3 hari, pukul 09:00 WITA. Tidak ada tugas kosong atau repost.</p>
            <p>Sinkronisasi berhasil terakhir: {{ $work['dealer']['last_success_at'] ?? 'Belum ada' }}. Unit: {{ count($work['rows']) / 3 }}. Aksi: {{ count($work['actions']) }}.</p>
            @if($work['dealer']['last_error'])<p role="alert">Sumber gagal: {{ $work['dealer']['last_error'] }}. Data lama dipertahankan, bukan Sold.</p>@endif
            <p>{{ $work['dealer']['sync_receipt']['coverage'] ?? 'Sumber belum dibaca.' }}</p>
            <x-filament::button wire:click="syncSource" wire:loading.attr="disabled">Periksa sumber sekarang (tanpa issue/post)</x-filament::button>
            <a href="{{ url('/dashboard/recurring-issue-monitor') }}">Monitor generator / dry-run</a>
            <details><summary>Konfirmasi kebijakan dealer — #1, tidak otomatis</summary>
                <p>Hanya konfirmasi setelah ada bukti dealer: izin promosi data/foto, stok terbarui, dan headline di halaman detail adalah harga cash (bukan kredit/DP/angsuran). Harga kredit, DP, angsuran dan tenor selalu terpisah.</p>
                <p>Status: {{ $work['dealer']['source_approved'] ? 'Dikonfirmasi' : 'Menunggu bukti; posting diblokir' }}</p>
                <label><input type="checkbox" wire:model="policyConfirmed"> Saya memverifikasi ketiga hal tersebut dengan dealer.</label>
                <textarea wire:model="evidence" aria-label="Bukti dealer" placeholder="Jawaban dealer / URL komentar #1 dan fakta terverifikasi"></textarea>
                <x-filament::button wire:click="approvePolicy">Simpan konfirmasi dealer</x-filament::button>
            </details>
        </x-filament::section>
        @if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <x-filament::section heading="Antrean live — sumber, mapping dan before/after">
            <div class="overflow-x-auto"><table class="w-full text-sm"><thead><tr><th>Mobil</th><th>Profil</th><th>Aksi / hold</th><th>Referensi</th></tr></thead><tbody>
                @foreach($work['rows'] as $row)
                    <tr wire:key="car-{{ $row['unit_id'] }}-{{ $row['seller_id'] }}" class="border-b">
                        <td class="p-2"><a href="{{ $row['source_url'] }}" target="_blank" rel="noopener noreferrer">#{{ $row['source_id'] }} {{ $row['title'] }}</a><br>
                            Cash: {{ $row['snapshot']['cash_price'] === null ? 'Belum dikonfirmasi' : number_format($row['snapshot']['cash_price']) }}<br>
                            Kredit: {{ number_format($row['snapshot']['credit_price'] ?? 0) }}; DP: {{ number_format($row['snapshot']['deposit'] ?? 0) }}; angsuran: {{ number_format($row['snapshot']['instalment'] ?? 0) }}; tenor: {{ $row['snapshot']['tenor'] ?? 'Tidak diketahui' }}
                            <button wire:click="selectUnit({{ $row['unit_id'] }})">Pilih mobil / mapping</button>
                        </td>
                        <td class="p-2">{{ $row['profile'] }}<br>{{ $row['seller_id'] }}</td>
                        <td class="p-2">{{ $row['action'] ?? 'Tidak ada aksi' }}<br>{{ $row['hold'] }}
                            @if($row['changes'])<details><summary>Before / after</summary><pre class="whitespace-pre-wrap">{{ json_encode($row['changes'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></details>@endif
                        </td>
                        <td class="p-2">@foreach($row['listings'] as $listing)
                            @if($listing['url'])<a href="{{ $listing['url'] }}" target="_blank" rel="noopener noreferrer">{{ $listing['url'] }}</a>@endif
                            <p>{{ $listing['status'] }} / versi {{ $listing['version'] }} <button wire:click="selectListing({{ $listing['id'] }})">Catat verifikasi</button></p>
                        @endforeach</td>
                    </tr>
                @endforeach
            </tbody></table></div>
        </x-filament::section>
        @if($unitId)
            <x-filament::section heading="Simpan mapping / bukti aktual">
                <p>Unit DB #{{ $unitId }}, versi {{ $unitVersion }}, hash {{ $sourceHash }}. Listing: {{ $listingId ?? 'Belum dipilih' }}. Jangan isi status berdasarkan percobaan; periksa hasil Facebook yang sebenarnya.</p>
                <div class="space-y-3">
                    <select wire:model="seller" aria-label="Profil pemilik">@foreach(\App\Services\SalesCars\CarInventory::PROFILES as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                    <input wire:model="url" aria-label="URL Facebook" placeholder="https://www.facebook.com/marketplace/item/ID/">
                    <textarea wire:model="evidence" aria-label="Bukti aktual" placeholder="Identitas pemilik, hasil owner/buyer, waktu, sumber, pemeriksaan duplikat. Tanpa password."></textarea>
                    @if(!$listingId)
                        <p>Reservasi sebelum submit hanya setelah pencarian semua status profil membuktikan tidak ada offer lama. Reservasi bukan posting. Jika hasil tidak jelas, catat unknown dan jangan submit ulang.</p>
                        <x-filament::button wire:click="reserve">Reservasi satu slot baru</x-filament::button>
                        <x-filament::button wire:click="importOffer">Impor URL offer historis (unknown)</x-filament::button>
                        <select wire:model="availability" aria-label="Stok terkonfirmasi"><option value="available">Available</option><option value="sold">Sold</option><option value="unavailable">Unavailable</option></select>
                        <x-filament::button wire:click="confirmAvailability">Catat stok dari bukti dealer</x-filament::button>
                    @else
                        <select wire:model="status" aria-label="Status aktual">@foreach(['unknown','under_review','active','rejected','sold','out_of_stock','deleted'] as $value)<option>{{ $value }}</option>@endforeach</select>
                        <input wire:model="ownerTime" aria-label="Waktu owner UTC" placeholder="Owner readback UTC: 2026-12-08T01:00:00Z">
                        <input wire:model="buyerTime" aria-label="Waktu buyer UTC" placeholder="Buyer independen UTC (wajib untuk active)">
                        <select wire:model="buyerSeller" aria-label="Profil buyer independen"><option value="">Pilih buyer independen</option>@foreach(\App\Services\SalesCars\CarInventory::PROFILES as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                        <input wire:model="submittedTime" aria-label="Waktu submit UTC" placeholder="Waktu submit asli UTC, kosong jika tidak diketahui">
                        <label><input type="checkbox" wire:model="aligned"> Saya memverifikasi seluruh detail tersimpan sesuai snapshot sumber saat ini (termasuk foto, harga cash/kredit/DP/tenor).</label>
                        <input wire:model="savedTitle" aria-label="Judul tersimpan" placeholder="Judul aktual tersimpan, harus sama sumber untuk baseline">
                        <input wire:model="savedCash" aria-label="Harga cash tersimpan" placeholder="Harga CASH aktual, angka rupiah penuh">
                        <x-filament::button wire:click="saveObservation">Simpan dan baca ulang hasil aktual</x-filament::button>
                    @endif
                </div>
            </x-filament::section>
            <x-filament::section heading="Riwayat append-only (100 event terbaru; semua event tetap tersimpan)">
                @foreach($this->history() as $event)
                    <details wire:key="car-history-{{ $event['id'] }}"><summary>#{{ $event['id'] }} {{ $event['created_at'] }} — {{ $event['action'] }}</summary>
                        <p>{{ $event['evidence'] }}</p><pre class="whitespace-pre-wrap">Before: {{ $event['before'] }}
After: {{ $event['after'] }}</pre>
                    </details>
                @endforeach
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
