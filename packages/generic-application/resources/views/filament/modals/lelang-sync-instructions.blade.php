@php
    /** @var string|null $lastSynced */
    $lastSynced = optional(\App\Models\AuctionSyncLog::query()->latest('id')->first()?->ended_at)->diffForHumans();
    $endpoint = url('/');
@endphp

<div class="space-y-4 text-sm">
    <div class="rounded-lg bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 px-4 py-3">
        <p class="font-medium text-amber-800 dark:text-amber-200">Kenapa harus dijalankan manual?</p>
        <p class="mt-1 text-amber-700 dark:text-amber-300">
            <code>api.lelang.go.id</code> memblokir koneksi dari IP non-Indonesia (termasuk Laravel Cloud / AWS).
            Solusinya: jalankan fetcher dari komputer atau VPS dengan IP Indonesia, datanya akan dikirim ke server ini via API.
        </p>
    </div>

    <div>
        <p class="font-semibold mb-2">Langkah 1 — Pastikan environment lokal sudah siap</p>
        <p class="mb-2 text-gray-700 dark:text-gray-300">
            Di komputer/VPS Indonesia yang akan jadi fetcher, clone repo & install dependency:
        </p>
<pre class="bg-gray-900 text-gray-100 rounded p-3 text-xs overflow-x-auto"><code>git clone &lt;repo&gt;
cd property-app
composer install</code></pre>
    </div>

    <div>
        <p class="font-semibold mb-2">Langkah 2 — Set env di mesin lokal</p>
        <p class="mb-2 text-gray-700 dark:text-gray-300">
            Tambahkan di <code>.env</code> lokal (NOT di Laravel Cloud — itu sudah punya token sendiri):
        </p>
<pre class="bg-gray-900 text-gray-100 rounded p-3 text-xs overflow-x-auto"><code>LELANG_INGEST_ENDPOINT={{ $endpoint }}
LELANG_INGEST_TOKEN=&lt;ambil dari Laravel Cloud env: LELANG_INGEST_TOKEN&gt;</code></pre>
    </div>

    <div>
        <p class="font-semibold mb-2">Langkah 3 — Jalankan fetcher</p>
<pre class="bg-gray-900 text-gray-100 rounded p-3 text-xs overflow-x-auto"><code>php artisan lelang:fetch-and-push</code></pre>
        <p class="mt-2 text-gray-700 dark:text-gray-300">
            Output akan menampilkan jumlah item per batch. Setelah selesai, data muncul di tabel ini.
            Bisa juga pakai <code>--dry-run</code> untuk uji fetch tanpa push.
        </p>
    </div>

    <div>
        <p class="font-semibold mb-2">Langkah 4 — Otomatisasi (opsional)</p>
        <p class="text-gray-700 dark:text-gray-300">
            Tambahkan cron di mesin Indonesia, misalnya tiap hari pukul 06:30 WITA:
        </p>
<pre class="bg-gray-900 text-gray-100 rounded p-3 text-xs overflow-x-auto"><code>30 6 * * *  cd /path/ke/repo && php artisan lelang:fetch-and-push &gt;&gt; storage/logs/lelang-push.log 2&gt;&amp;1</code></pre>
    </div>

    @if ($lastSynced)
        <div class="text-xs text-gray-500 dark:text-gray-400 pt-2 border-t border-gray-200 dark:border-gray-700">
            Sinkron terakhir berhasil: <strong>{{ $lastSynced }}</strong>
        </div>
    @endif
</div>
