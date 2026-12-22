<?php

namespace App\Services;

use App\Jobs\CreatePropertyMarketplaceIssue;
use App\Models\FbMarketplaceListing;
use App\Models\FbMarketplaceProperty;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
/** Web-only workflow. This service NEVER posts, edits or deletes a Facebook offer. */
class FbMarketplaceWorkflow
{
    use \App\RuntimeConfig\Generated\C_a87c632faffa9b4f6f0e2c00;
    public const SOURCE_CLOCK_GUARD = 'fb-relevant-title-price-clock-v1';
    private array $dailyCounts = [];
    private ?array $cutover = null;
    private ?array $assignmentHistory = null;
    private array $assignmentReservations = [];
    private ?bool $mappingHoldsWaived = null;
    public const TARGET = 3;
    public const PHOTO_POLICY_VERSION = 'fb-one-photo-variants-v1';
    public const PHOTO_GUIDANCE = 'Gunakan tepat 1 gambar per listing baru (A/B/C); prioritaskan foto sumber autentik same-property yang relevan dan berbeda per varian pada profil yang sama. A biasanya memakai Gambar Utama; B/C memilih sudut, interior atau aerial terverifikasi dari galeri lengkap. Jika foto kurang dari 3 atau seluruh foto relevan sudah dipakai, ikuti pengecualian poster sumber pada fb-source-photo-poster-v1; bukan izin mengarang foto properti atau menyamarkan duplikat. Satu foto bukan jaminan approval. Jangan memangkas listing lama otomatis; penolakan/duplikat atau submission belum pasti tetap menghentikan varian berikutnya.';
    public const POSTER_POLICY_VERSION = 'fb-source-photo-poster-v1';
    public const IMAGE_PRICE_POLICY_VERSION = 'fb-price-free-images-v1';
    public const IMAGE_PRICE_GUIDANCE = 'Keputusan owner 29 November 2026 — gambar tanpa harga: jangan pernah menambahkan harga pada gambar listing baru, termasuk foto, poster sumber dan desain AI untuk A/B/C atau kandidat recovery yang sudah diizinkan. Jangan mencantumkan nominal, Rp/IDR, harga per are/global/sewa, periode harga, harga mulai, diskon atau harga coret di dalam gambar; harga dapat berubah. Prompt desain wajib meminta gambar tanpa harga, lalu output diperiksa sebelum upload. Harga current dan basis/periode tetap benar pada field harga Facebook serta penyebutan harga di judul/deskripsi; jangan menghapus harga teks untuk memenuhi aturan gambar. Jika foto sumber sudah memuat harga, pilih sumber autentik same-property lain tanpa harga atau hold bila tidak ada; jangan retouch/crop untuk menyamarkan duplikat. Aturan ini menggantikan contoh/prompt lama yang memasukkan harga ke poster hanya untuk aset berikutnya, bukan izin mengedit/menghapus foto atau disclosure pada offer lama. Pertahankan source, original media, prompt/hash, histori, skips/holds, slot dan bukti approval; tidak ada repost, automatic image edit atau jaminan approval.';
    public const POSTER_GUIDANCE = 'Keputusan owner 29 November 2026: untuk posting properti reguler pada tiga profil mapped, kekurangan foto relevan berbeda boleh diselesaikan dengan desain poster AI dari foto sumber autentik properti yang sama, setelah source Published/current facts, identitas dan slot historis terverifikasi. Periksa foto sumber dan output; ubah desain/tipografi/layout saja, jangan menciptakan sudut/ruangan/bangunan, kondisi lahan, batas kavling atau fitur baru, memakai properti lain, atau menyebut poster sebagai foto properti baru. Desain bersih: tidak perlu footer deklarasi AI atau catatan penjelasan tambahan pada gambar/caption; label AI native Facebook yang diwajibkan tetap diaktifkan bila tersedia, dan konteks faktual yang diperlukan agar tidak menyesatkan tetap benar. Jangan menghapus disclosure/foto pada listing lama secara massal. Simpan source URL/hash, prompt, output hash dan exact hasil di inventaris web. Untuk existing offer yang secara eksplisit ditolak karena foto/duplikat, poster hanya kandidat untuk satu pemulihan in-place melalui Update photo/Edit resmi pada item yang sama jika Facebook mengizinkan; bukan posting pengganti, photo churn atau cara melewati larangan. Izin scoped edit dan konfirmasi action-time penghapusan foto permanen tetap wajib. Pertahankan rejection/history dan hentikan varian berikutnya sampai pemulihan exact owner + buyer terverifikasi. Poster tidak melepas permanent skips/holds, mengatasi fakta/mapping hilang, membuka slot tambahan atau menjamin approval. Tanpa foto sumber layak, atau warning tetap ada, pertahankan hold; jangan fabricate success. Target tetap 3 approved/active per profil, simpan/readback tiap submit, lalu verifikasi setiap owner dan buyer independen. Tidak berlaku otomatis pada Rumah123, lelang atau produk; tanpa grup/biaya, tidak ada upload server otomatis.';
    public const SUBMISSION_POLICY_VERSION = 'fb-submit-verified-slots-v1';
    public const SUBMISSION_GUIDANCE = 'Keputusan owner 28 November 2026: upload seluruh slot tersisa yang terverifikasi tanpa menunggu approval A sebelum B/C. Tetap satu tindakan submit in flight per profil: simpan exact seller/item URL, waktu submit asli dan hasil owner under_review di inventaris web lalu reload/readback sebelum slot berikutnya. Pending terkonfirmasi tetap memakai slot dan bukan approved; jangan repost. Pending lama/tidak lengkap/stale, hasil unknown/timeout, rejection/duplicate, reservasi belum pasti, skips/holds dan batas Facebook tetap menahan posting. Hentikan jika penolakan atau ketidakpastian muncul. Setelah batch, cek tiap exact owner + buyer independen, simpan hasil aktual; tutup hanya setelah 3 approved/active per profil atau disposition owner exact.';
    public const IMPORT_KEY = 'fb-marketplace-web-native-import-v1';
    public const UPDATE_ISSUE_POLICY = 'fb-marketplace-actionable-update-generator-v2';
    public const EVIDENCE_GUARD = 'fb-approval-after-negative-observation-v1';
    public const TITLE_PRICE_FIELDS = ['title', 'price', 'price_per', 'type', 'hide_price'];
    public function profiles(): array
    {
        return collect(json_decode(file_get_contents(base_path('.github/data/fb-marketplace-accounts.json')), true, flags: JSON_THROW_ON_ERROR)['accounts'])->filter(fn($p) => ($p['dailyMarketplaceEnabled'] ?? true) !== false)->keyBy('facebookSellerId')->all();
    }
    public function snapshot(Property $property): array
    {
        return ['property_id' => $property->id, 'title' => (string) $property->title, 'price' => $property->hide_price ? null : number_format((float) $property->harga_jual, 2, '.', ''), 'price_per' => (string) $property->harga_per, 'type' => (string) $property->type, 'hide_price' => (bool) $property->hide_price];
    }
    public function propertyCreated(Property $property): void
    {
        if (!Schema::hasTable('fb_marketplace_properties')) {
            return;
            // Earlier historical migrations may create properties before this additive schema exists.
        }
        FbMarketplaceProperty::firstOrCreate(['property_id' => $property->id], ['origin' => 'new']);
        $this->published($property);
    }
    public function published(Property $property): void
    {
        if (!Schema::hasTable('fb_marketplace_properties')) {
            return;
        }
        $work = FbMarketplaceProperty::where('property_id', $property->id)->first();
        if ($property->status === 'Published' && $work?->origin === 'new' && $work->issue_state === 'pending') {
            CreatePropertyMarketplaceIssue::dispatch($property->id)->afterCommit();
        }
    }
    public function imported(): bool
    {
        return RecurringIssueState::where('key', self::IMPORT_KEY)->exists();
    }
    public function assertLegacyWritable(string $key): void
    {
        if ($key === 'marketplace-properties' && $this->imported()) {
            throw ValidationException::withMessages(['ledger_file' => 'Cutover selesai: ledger properti lama hanya arsip baca. Catat hasil baru di Inventaris FB Marketplace; histori tidak ditimpa.']);
        }
    }
    /** Copy, never move/rewrite, exact legacy records. No inferred approvals or fresh timestamps. */
    public function importLegacy(): int
    {
        // Share the legacy writer lock: a file/audit save cannot race the cutover.
        return Cache::lock('recurring-ledger:marketplace-properties', 600)->block(5, function () {
            return DB::transaction(function () {
                if ($this->imported()) {
                    return 0;
                }
                $ledger = RecurringIssueState::where('key', 'marketplace-properties')->lockForUpdate()->first()?->payload;
                if (!is_array($ledger) || !is_array($ledger['marketplace_inventory']['profiles'] ?? null)) {
                    throw ValidationException::withMessages(['import' => 'Inventaris lama belum tersedia; tidak ada data dihapus.']);
                }
                $count = 0;
                $legacyHolds = $legacyUnmapped = [];
                foreach ($ledger['marketplace_inventory']['profiles'] as $profile) {
                    $seller = (string) ($profile['seller_id'] ?? '');
                    if (!isset($this->profiles()[$seller])) {
                        continue;
                    }
                    $contexts = [];
                    foreach (['audit_observations', 'audit_observation_history', 'planning_holds'] as $kind) {
                        foreach ($profile[$kind] ?? [] as $row) {
                            $contexts[$this->itemId($row['marketplace_url'])][$kind][] = $row;
                        }
                    }
                    foreach ($ledger['marketplace_sheet_reconciliation']['records'] ?? [] as $row) {
                        if (($row['seller_id'] ?? null) === $seller) {
                            $contexts[$this->itemId($row['marketplace_url'])]['archived_reconciliation'][] = $row;
                        }
                    }
                    foreach ($profile['planning_holds'] ?? [] as $hold) {
                        foreach ($hold['possible_property_ids'] ?? [] as $possible) {
                            $legacyHolds[$seller][(string) $possible][] = $this->itemId($hold['marketplace_url']);
                        }
                    }
                    $legacyUnmapped[$seller] = array_map($this->itemId(...), $profile['unmatched_offer_urls'] ?? []);
                    foreach ($profile['offers'] ?? [] as $offer) {
                        if (($offer['mapping_verified'] ?? false) !== true) {
                            continue;
                        }
                        $property = Property::withTrashed()->find($offer['property_id']);
                        if (!$property) {
                            throw ValidationException::withMessages(['import' => 'Sumber legacy tidak ditemukan; impor dibatalkan tanpa perubahan parsial.']);
                        }
                        $id = $this->itemId($offer['marketplace_url'] ?? '');
                        $context = $contexts[$id] ?? [];
                        $lastMaintenance = collect($offer['maintenance_history'] ?? [])->last();
                        $held = str_starts_with($lastMaintenance['outcome'] ?? '', 'held_') || !empty($context['planning_holds']);
                        // Flags were sometimes retained on parent observations rather than offers.
                        $protected = ($offer['permanent_skip'] ?? false) || ($offer['accepted_exception'] ?? false) || $held;
                        foreach ($context as $records) {
                            foreach ($records as $record) {
                                $protected = $protected || ($record['permanent_skip'] ?? false) || ($record['accepted_exception'] ?? false);
                            }
                        }
                        // Explicit owner-retained photo hold; do not silently release it on cutover.
                        if ($seller === \App\Support\RuntimePolicy::text('extension.texts.T_2bf8f65a834ff048ae427888') && $id === \App\Support\RuntimePolicy::text('extension.texts.T_c2929db55b177839ea96e6d8')) {
                            $protected = true;
                            $context['owner_retained_hold'] = [['reason' => 'Owner explicitly retained the Samplangan #229 first-photo discrepancy; preserve unchanged. General manual §1.1 / #2117 owner decision.']];
                        }
                        $existing = FbMarketplaceListing::where('item_id', $id)->first();
                        if ($existing) {
                            if ($existing->property_id !== $property->id || $existing->seller_id !== $seller) {
                                throw ValidationException::withMessages(['import' => 'Konflik exact item/seller/property; tidak ditimpa.']);
                            }
                            $before = $existing->toArray();
                            $context['pre_cutover_web_payload'] = $existing->legacy_payload;
                            $existing->update(['protected' => $existing->protected || $protected, 'legacy_payload' => [...$offer, '_web_native_context' => $context], 'version' => $existing->version + 1]);
                            $this->event($existing, $before, 'legacy_context_preserved');
                            $count++;
                            continue;
                        }
                        FbMarketplaceProperty::firstOrCreate(['property_id' => $property->id], ['origin' => 'legacy', 'issue_state' => 'not_requested']);
                        $listing = FbMarketplaceListing::create(['property_id' => $property->id, 'seller_id' => $seller, 'item_id' => $id, 'url' => 'https://www.facebook.com/marketplace/item/' . $id . '/', 'status' => $offer['status'], 'legacy' => true, 'protected' => $protected, 'source_snapshot' => $offer['source_snapshot'] ?? null, 'legacy_payload' => [...$offer, '_web_native_context' => $context], 'observed_at' => filled($offer['verified_at'] ?? null) ? $this->time($offer['verified_at']) : null, 'submitted_at' => filled($offer['submitted_at'] ?? null) ? $this->time($offer['submitted_at']) : null, 'evidence' => 'Impor historis exact seller/item; bukan verifikasi approval, fakta atau baseline baru.']);
                        $this->event($listing, null, 'legacy_import');
                        $count++;
                    }
                }
                RecurringIssueState::create(['key' => self::IMPORT_KEY, 'payload' => ['imported_at' => now()->toIso8601String(), 'listings' => $count, 'legacy_archive_key' => 'marketplace-properties', 'archive_unchanged' => true, 'legacy_possible_property_holds' => $legacyHolds, 'legacy_unmapped_items' => $legacyUnmapped, 'unmatched_observations_assignments_holds_skips_receipts' => 'Preserved in original private web ledger; never discarded.']]);
                $this->cutover = null;
                return $count;
            });
        });
    }
    public function itemId(string $url): string
    {
        if (!preg_match('~^https://(?:www\.|web\.|m\.)?facebook\.com/marketplace/item/([1-9][0-9]*)/?(?:\?[^#]*)?(?:#.*)?$~', $url, $m)) {
            throw ValidationException::withMessages(['url' => 'Masukkan URL exact Facebook Marketplace item.']);
        }
        return $m[1];
    }
    /** Store an actual observation with optimistic concurrency; never execute a platform action. */
    public function record(array $input, ?int $id = null, ?int $version = null): FbMarketplaceListing
    {
        return DB::transaction(function () use ($input, $id, $version) {
            $property = Property::withTrashed()->lockForUpdate()->findOrFail($input['property_id']);
            $seller = (string) $input['seller_id'];
            if (!isset($this->profiles()[$seller])) {
                throw ValidationException::withMessages(['seller_id' => 'Profil tidak aktif/tidak terpetakan.']);
            }
            $item = $this->itemId($input['url']);
            if (!$id && in_array($item, $this->cutover()['legacy_unmapped_items'][$seller] ?? [], true)) {
                throw ValidationException::withMessages(['url' => 'Item legacy belum terpetakan; jangan menimpa hold/waiver dengan record baru. Rekonsiliasi exact mapping dahulu.']);
            }
            $listing = $id ? FbMarketplaceListing::lockForUpdate()->findOrFail($id) : new FbMarketplaceListing();
            if ($listing->exists && ($listing->version !== $version || $listing->protected || $listing->property_id !== $property->id || $listing->seller_id !== $seller || $listing->item_id !== $item)) {
                throw ValidationException::withMessages(['url' => 'Data berubah, dilindungi, atau identitas berbeda. Muat ulang; histori tidak ditimpa.']);
            }
            if (!$id && FbMarketplaceListing::where('item_id', $item)->exists()) {
                throw ValidationException::withMessages(['url' => 'Item sudah tercatat. Buka record yang sama; jangan tambah duplikat.']);
            }
            if (!in_array($input['status'], ['active', 'under_review', 'rejected', 'unknown', 'sold', 'out_of_stock', 'deleted'], true)) {
                throw ValidationException::withMessages(['status' => 'Status tidak valid.']);
            }
            $observed = $this->time($input['observed_at']);
            $owner = filled($input['owner_verified_at'] ?? null) ? $this->time($input['owner_verified_at']) : null;
            $buyer = filled($input['buyer_verified_at'] ?? null) ? $this->time($input['buyer_verified_at']) : null;
            $submitted = filled($input['submitted_at'] ?? null) ? $this->time($input['submitted_at']) : $listing->submitted_at;
            if ($listing->exists && $listing->observed_at && $observed->lt($listing->observed_at)) {
                throw ValidationException::withMessages(['observed_at' => 'Observasi lebih lama tidak boleh menimpa hasil terbaru.']);
            }
            if ($listing->submitted_at && $submitted && !$listing->submitted_at->equalTo($submitted)) {
                throw ValidationException::withMessages(['submitted_at' => 'Waktu submit asli dipertahankan; bukan tanggal edit/approval/impor.']);
            }
            foreach (array_filter([$observed, $owner, $buyer, $submitted]) as $time) {
                if ($time->isFuture() || $time->gt($observed)) {
                    throw ValidationException::withMessages(['observed_at' => 'Waktu harus nyata, tidak mendatang dan tidak melebihi waktu observasi.']);
                }
            }
            $aligned = ($input['aligned'] ?? false) === true;
            if (($input['status'] === 'active' || $aligned) && (!$owner || !$buyer || mb_strlen(trim($input['evidence'] ?? '')) < 20)) {
                throw ValidationException::withMessages(['evidence' => 'Aktif/baseline perlu bukti exact owner + buyer berbeda dan hasil tersimpan; bukan sekadar Stok Ada.']);
            }
            if ($listing->exists && ($input['status'] === 'active' || $aligned)) {
                $negative = $this->latestNegativeObservation($listing);
                if ($negative && ($owner->lte($negative) || $buyer->lte($negative))) {
                    throw ValidationException::withMessages(['evidence' => 'Owner dan buyer harus dicek kembali setelah observasi review/rejection/unavailable terakhir; bukti approval lama tidak dapat dipakai ulang.']);
                }
            }
            $buyerSeller = (string) ($input['buyer_seller_id'] ?? '');
            if (($input['status'] === 'active' || $aligned) && ($buyerSeller === $seller || !isset($this->profiles()[$buyerSeller]))) {
                throw ValidationException::withMessages(['buyer_seller_id' => 'Buyer harus akun terpetakan yang berbeda dari pemilik offer.']);
            }
            if ($aligned && ($property->trashed() || $property->status !== 'Published' || $property->hide_price || $input['status'] !== 'active')) {
                throw ValidationException::withMessages(['aligned' => 'Baseline hanya untuk sumber Published dengan harga terbuka dan offer aktif terverifikasi.']);
            }
            $sourceChangedAt = $property->fb_title_price_changed_at ?? $property->updated_at;
            if ($aligned && ($owner->lt($sourceChangedAt) || $buyer->lt($sourceChangedAt))) {
                throw ValidationException::withMessages(['aligned' => 'Sumber telah diperbarui setelah bukti owner/buyer. Verifikasi hasil terbaru, jangan menyalin tanggal lama ke baseline current.']);
            }
            if ($aligned && !hash_equals(hash('sha256', json_encode($this->snapshot($property), JSON_THROW_ON_ERROR)), $input['source_hash'] ?? '')) {
                throw ValidationException::withMessages(['aligned' => 'Sumber berubah sejak form dibuka; cek Facebook dan sumber terbaru sebelum menyimpan baseline.']);
            }
            $before = $listing->exists ? $listing->toArray() : null;
            $listing->fill(['property_id' => $property->id, 'seller_id' => $seller, 'item_id' => $item, 'url' => 'https://www.facebook.com/marketplace/item/' . $item . '/', 'status' => $input['status'], 'approval_verified' => $input['status'] === 'active' && $owner !== null && $buyer !== null, 'evidence' => trim($input['evidence'] ?? ''), 'observed_at' => $observed, 'owner_verified_at' => $owner, 'buyer_verified_at' => $buyer, 'submitted_at' => $submitted, 'buyer_seller_id' => $buyer ? $buyerSeller : null, 'version' => $listing->exists ? $listing->version + 1 : 1]);
            if ($aligned) {
                $listing->source_snapshot = $this->snapshot($property);
                $listing->baseline_verified = true;
            }
            $listing->save();
            $this->dailyCounts = [];
            $this->event($listing, $before, $aligned ? 'verified_alignment' : 'status_observation');
            return $listing->fresh();
        });
    }
    private function event(FbMarketplaceListing $listing, ?array $before, string $kind): void
    {
        DB::table('fb_marketplace_listing_events')->insert(['listing_id' => $listing->id, 'actor_id' => auth()->id(), 'kind' => $kind, 'before' => $before ? json_encode($before, JSON_THROW_ON_ERROR) : null, 'after' => json_encode($listing->fresh()->toArray(), JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }
    /** Append-only events retain invalidation even through unknown/import/status
     * transitions. Never use event created_at as a fabricated platform date. */
    private function latestNegativeObservation(FbMarketplaceListing $listing): ?CarbonImmutable
    {
        $latest = $listing->status !== 'active' && $listing->observed_at ? CarbonImmutable::instance($listing->observed_at) : null;
        foreach (DB::table('fb_marketplace_listing_events')->where('listing_id', $listing->id)->orderBy('id')->cursor() as $event) {
            foreach (['before', 'after'] as $side) {
                $state = json_decode($event->{$side} ?? 'null', true, flags: JSON_THROW_ON_ERROR);
                if (isset($state['status'], $state['observed_at']) && $state['status'] !== 'active') {
                    $at = CarbonImmutable::parse($state['observed_at']);
                    if (!$latest || $at->gt($latest)) {
                        $latest = $at;
                    }
                }
            }
        }
        return $latest;
    }
    public function differences(FbMarketplaceListing $listing): array
    {
        if (!$listing->property || $listing->property->status !== 'Published') {
            return ['availability' => ['status' => $listing->property?->status ?? 'unavailable']];
        }
        $baseline = $listing->baseline_verified ? $listing->source_snapshot : app(FbMarketplaceHistoricalBaselines::class)->acceptedSource($listing);
        if (!$baseline) {
            return ['baseline' => ['status' => 'Belum diverifikasi; jangan menebak hasil dari impor historis.']];
        }
        $diff = [];
        foreach ($this->snapshot($listing->property) as $key => $value) {
            if (($baseline[$key] ?? null) !== $value) {
                $diff[$key] = ['before' => $baseline[$key] ?? null, 'after' => $value];
            }
        }
        return $diff;
    }
    /** Shared read-only queue; explicit Sold/Cancel is actionable without a price baseline. */
    public function updateWork(bool $showBaselines = false): array
    {
        $rows = [];
        $baseline = $updates = $availability = $other = 0;
        // Group-only references retain raw status/history, but are not a second
        // Marketplace ad to edit. Invalid links remain visible in posting guards.
        $groupReferences = DB::table('fb_marketplace_reference_links')->pluck('reference_id')->all();
        foreach (FbMarketplaceListing::select(['id', 'property_id', 'seller_id', 'item_id', 'url', 'status', 'source_snapshot', 'baseline_verified', 'legacy', 'accepted_title_price_baseline'])->with('property:id,title,slug,status,harga_jual,harga_per,type,hide_price')->where('protected', false)->whereIn('seller_id', array_keys($this->profiles()))->whereIn('status', ['active', 'under_review', 'unknown'])->lazyById(100) as $listing) {
            if (in_array($listing->id, $groupReferences, true)) {
                continue;
            }
            $diff = $this->differences($listing);
            $titlePrice = array_intersect_key($diff, array_flip(self::TITLE_PRICE_FIELDS));
            if ($titlePrice !== []) {
                $updates++;
            } elseif (in_array($diff['availability']['status'] ?? null, ['Sold', 'Cancel'], true)) {
                $availability++;
            } elseif ($diff !== []) {
                $other++;
            }
            if (isset($diff['baseline'])) {
                $baseline++;
                if (!$showBaselines) {
                    continue;
                }
            }
            if ($diff !== []) {
                $rows[] = ['listing' => $listing, 'diff' => $diff, 'title_price_update' => $titlePrice !== [], 'baseline_kind' => $listing->baseline_verified ? 'verified_alignment' : (app(FbMarketplaceHistoricalBaselines::class)->acceptedSource($listing) ? 'owner_accepted_history' : null)];
            }
        }
        return ['rows' => $rows, 'baseline_count' => $baseline, 'title_price_update_count' => $updates, 'availability_update_count' => $availability, 'other_review_count' => $other];
    }
    /** Read-only eligibility shared with the hourly recurring issue runner. */
    public function updateIssueDecision(?array $work = null): array
    {
        $work ??= $this->updateWork();
        $pending = $work['title_price_update_count'] + ($work['availability_update_count'] ?? 0);
        return ['version' => self::UPDATE_ISSUE_POLICY, 'read_only' => true, 'allow_update_issue' => $pending > 0, 'pending_update_count' => $pending, 'title_price_update_count' => $work['title_price_update_count'], 'availability_update_count' => $work['availability_update_count'] ?? 0, 'baseline_count' => $work['baseline_count'], 'other_review_count' => $work['other_review_count'], 'mode' => 'Hourly web issue generator; reuse any previous open task. No Facebook writer.', 'reason' => $pending > 0 ? 'Website title/price or explicit Sold/Cancel changes need existing-offer reconciliation.' : 'No actionable Facebook Marketplace source changes; no update issue or occurrence comment. Preserve baseline reviews, skips and holds.'];
    }
    public function progress(Property $property): array
    {
        $listings = $property->relationLoaded('fbMarketplaceListings') ? $property->fbMarketplaceListings : FbMarketplaceListing::where('property_id', $property->id)->get();
        $result = [];
        $links = collect(app(FbMarketplaceReferenceLinks::class)->forProperty($property->id));
        $legacyAliasService = FbMarketplaceLegacyAlias275::forProperty($property->id);
        $legacyAlias = $legacyAliasService?->link($property->id);
        $ni275Policy = app(FbMarketplaceNiWayan275Continuation::class)->policy($property->id);
        $ni276Alias = $property->id === 276 ? app(FbMarketplaceBeng276NiAlias::class)->link(276) : null;
        $ni276Extra = $property->id === 276 ? app(FbMarketplaceBeng276ExtraSlot::class)->policy(276) : null;
        $ni342Extra = app(FbMarketplaceNiWayan342ExtraSlot::class)->policy($property->id);
        $c2n = app(FbMarketplaceC2nContinuation::class)->policies($property->id);
        $kutuh305 = app(FbMarketplaceKutuh305Decisions::class)->policy($property->id);
        $mandangan130 = $property->id === 130 ? app(FbMarketplaceMandangan130Reservation::class)->policy(130) : null;
        $sinta161 = $property->id === 161 ? app(FbMarketplaceSinta161Reservation::class)->policy(161) : null;
        $ukir270 = $property->id === 270 ? app(FbMarketplaceUkir270Continuation::class)->policy(270) : null;
        $serongga162 = $property->id === 162 ? app(FbMarketplaceSerongga162Reservation::class)->policy(162) : null;
        $darmasaba320 = $property->id === 320 ? app(FbMarketplaceDarmasaba320Reservation::class)->policy(320) : null;
        $segara326 = $property->id === 326 ? app(FbMarketplaceSegara326History::class)->policy(326) : null;
        $beng278 = $property->id === 278 ? app(FbMarketplaceBeng278History::class)->policy(278) : null;
        $mengwi279 = $property->id === 279 ? app(FbMarketplaceMengwi279History::class)->policy(279) : null;
        $ni282 = $property->id === 282 ? app(FbMarketplaceNi282ReservationDeletion::class)->policy(282) : null;
        $saba311 = $property->id === 311 ? app(FbMarketplaceSaba311History::class)->policy(311) : null;
        $celuk290 = $property->id === 290 ? app(FbMarketplaceCeluk290History::class)->policy(290) : null;
        $celuk288 = $property->id === 288 ? app(FbMarketplaceCeluk288History::class)->policy(288) : null;
        $renon302 = $property->id === 302 ? app(FbMarketplaceRenon302Continuation::class)->policy(302) : null;
        $ersa356 = $property->id === 356 ? app(FbMarketplaceErsa356Continuation::class)->policy(356) : null;
        $ersa355 = $property->id === 355 ? app(FbMarketplaceErsa355Continuation::class)->policy(355) : null;
        $ersa351 = $property->id === 351 ? app(FbMarketplaceErsa351Continuation::class)->policy(351) : null;
        $ersa349 = $property->id === 349 ? app(FbMarketplaceErsa349Continuation::class)->policy(349) : null;
        $blah147 = $property->id === 147 ? ['ni' => app(FbMarketplaceBlahbatuh147History::class)->policy('ni'), 'pak' => app(FbMarketplaceBlahbatuh147History::class)->policy('pak')] : [];
        foreach ($this->profiles() as $seller => $profile) {
            $offers = $listings->where('seller_id', (string) $seller);
            $profileLinks = $links->where('seller_id', (string) $seller);
            $referenceIds = $profileLinks->pluck('reference_id')->all();
            $approved = $offers->whereNotIn('id', $referenceIds)->where('status', 'active')->where('approval_verified', true)->count();
            $history = $this->assignmentHistory()[$seller][$property->id] ?? [];
            $reservations = $this->assignmentReservations[$seller][$property->id] ?? 0;
            // Exact native observations may officially recover the same old item;
            // missing native rows must never free a submitted/rejected historical slot.
            foreach ($offers as $offer) {
                $history[$offer->item_id] = $offer->status;
            }
            if ($property->id === 351 && (string) $seller === FbMarketplaceErsa351Continuation::SELLER) {
                // Exact #2311 owner decision: the preserved archived rejection consumes a slot
                // even though cutover left it unmatched. Do not fabricate a native mapped row.
                $history[FbMarketplaceErsa351Continuation::REJECTED] ??= 'rejected';
            }
            $released = collect([...app(FbMarketplaceOwnerDeletion::class)->releasedItems(), ...app(FbMarketplaceNiWayan315Deletion::class)->releasedItems(), ...app(FbMarketplacePakyan315Deletion::class)->releasedItems(), ...app(FbMarketplacePakyan275Deletion::class)->releasedItems(), ...app(FbMarketplacePakyan259Deletion::class)->releasedItems(), ...$property->id === 205 ? app(FbMarketplacePakyan205Deletion::class)->releasedItems() : [], ...$property->id === 246 ? app(FbMarketplacePakyan246Deletion::class)->releasedItems() : [], ...$property->id === 276 ? app(FbMarketplacePakyan276Deletion::class)->releasedItems() : [], ...$property->id === 277 ? app(FbMarketplaceErsa277Deletion::class)->releasedItems() : [], ...$property->id === 277 ? app(FbMarketplacePakyan277Deletion::class)->releasedItems() : [], ...$property->id === 279 ? app(FbMarketplacePakyan279Deletion::class)->releasedItems() : [], ...$property->id === 282 ? app(FbMarketplacePakyan282Deletion::class)->releasedItems() : [], ...$property->id === 133 ? app(FbMarketplacePakyan133History::class)->releasedItems() : [], ...$property->id === 273 ? app(FbMarketplacePakyan273Deletion::class)->releasedItems() : [], ...app(FbMarketplaceNiWayan327Deletion::class)->releasedItems(), ...app(FbMarketplaceNiWayan363Deletion::class)->releasedItems(), ...$property->id === 367 ? app(FbMarketplaceNiWayan367Deletion::class)->releasedItems() : [], ...$property->id === 347 ? app(FbMarketplaceNiWayan347Deletion::class)->releasedItems() : [], ...$property->id === 334 ? app(FbMarketplacePakyan334Deletion::class)->releasedItems() : [], ...$property->id === 330 ? app(FbMarketplacePakyan330Deletion::class)->releasedItems() : [], ...$property->id === 331 ? app(FbMarketplacePakyan331Deletion::class)->releasedItems() : [], ...$property->id === 311 ? app(FbMarketplaceSaba311History::class)->releasedItems() : [], ...$property->id === 290 ? app(FbMarketplaceCeluk290History::class)->releasedItems() : [], ...$property->id === 288 ? app(FbMarketplaceCeluk288History::class)->releasedItems() : [], ...$property->id === 302 ? app(FbMarketplaceRenon302Continuation::class)->releasedItems() : [], ...$property->id === 356 ? app(FbMarketplaceNiWayan356Deletion::class)->releasedItems() : [], ...$property->id === 351 ? app(FbMarketplaceNiWayan351Deletion::class)->releasedItems() : [], ...$property->id === 374 ? app(FbMarketplaceNiWayan374Deletion::class)->releasedItems() : [], ...app(FbMarketplaceNiWayan342Deletion::class)->releasedItems(), ...app(FbMarketplaceNiWayan348Continuation::class)->releasedItems(), ...app(FbMarketplacePakyan348Deletion::class)->releasedItems(), ...app(FbMarketplacePakyan363CDeletion::class)->releasedItems(), ...app(FbMarketplacePakyan264Deletion::class)->releasedItems(), ...app(FbMarketplacePakyan263Deletion::class)->releasedItems()])->where('seller_id', (string) $seller)->where('property_id', $property->id)->keyBy('item_id');
            // Exact owner disposition only. A generic deleted/Sold/OOS status is NOT a reset.
            // If an offer is subsequently recovered or becomes uncertain again, it counts normally.
            $capacityHistory = array_filter($history, function ($status, $item) use ($released, $offers) {
                $decision = $released->get((string) $item);
                $native = $offers->firstWhere('item_id', (string) $item);
                return !$decision || ($native ? $native->status !== 'deleted' : !($decision['archive_only'] ?? false));
            }, ARRAY_FILTER_USE_BOTH);
            $ownerDeletedReleased = count($history) - count($capacityHistory);
            if (($kutuh305['valid'] ?? false) && (string) $seller === FbMarketplaceKutuh305Decisions::PAKYAN) {
                foreach (FbMarketplaceKutuh305Decisions::DELETED as $item) {
                    if (isset($capacityHistory[$item])) {
                        unset($capacityHistory[$item]);
                        $ownerDeletedReleased++;
                    }
                }
                // Same original group post, recovered officially as one Marketplace offer.
                // Preserve native negative-review history; never fabricate its approval.
                unset($capacityHistory[FbMarketplaceKutuh305Decisions::REFERENCE]);
            }
            $c2nDeleted = $c2n[FbMarketplaceC2nContinuation::DELETION] ?? null;
            if ($c2nDeleted && $c2nDeleted['valid'] && (string) $seller === FbMarketplaceC2nContinuation::PAKYAN && isset($capacityHistory[FbMarketplaceC2nContinuation::ARCHIVE_PAKYAN])) {
                unset($capacityHistory[FbMarketplaceC2nContinuation::ARCHIVE_PAKYAN]);
                $ownerDeletedReleased++;
            }
            $linkedReferences = $profileLinks->where('valid', true)->pluck('reference_item')->all();
            $capacityHistory = array_diff_key($capacityHistory, array_flip($linkedReferences));
            $linkConflict = $profileLinks->contains('valid', false);
            $legacyAliasCount = 0;
            $capacityLimit = self::TARGET;
            if ($renon302 && (string) $seller === FbMarketplaceRenon302Continuation::SELLER) {
                $linkConflict = $linkConflict || !$renon302['valid'];
                if ($renon302['valid']) {
                    $capacityLimit = 4;
                    // #2341 only; old rejected C still consumes one slot.
                }
            }
            if ($ersa349 && (string) $seller === FbMarketplaceErsa349Continuation::SELLER) {
                $linkConflict = $linkConflict || !$ersa349['valid'];
                if ($ersa349['valid']) {
                    $capacityLimit = 4;
                    // #2313 only: waived rejection remains counted and untouched.
                }
            }
            if ($ersa351 && (string) $seller === FbMarketplaceErsa351Continuation::SELLER) {
                $linkConflict = $linkConflict || !$ersa351['valid'];
                if ($ersa351['valid']) {
                    $capacityLimit = 4;
                    // Only #2311; original rejection still counts.
                }
            }
            if ($ersa355 && (string) $seller === FbMarketplaceErsa355Continuation::SELLER) {
                $linkConflict = $linkConflict || !$ersa355['valid'];
                if ($ersa355['valid']) {
                    $capacityLimit = 4;
                    // Exact #2308 decision; counted old rejection stays unchanged.
                }
            }
            if ($ersa356 && (string) $seller === FbMarketplaceErsa356Continuation::SELLER) {
                $linkConflict = $linkConflict || !$ersa356['valid'];
                if ($ersa356['valid']) {
                    $capacityLimit = 4;
                    // Exact #2307 owner exception; old rejection still counts.
                }
            }
            if ($kutuh305) {
                $linkConflict = $linkConflict || !$kutuh305['valid'];
                if ($kutuh305['valid'] && (string) $seller === FbMarketplaceKutuh305Decisions::NI) {
                    $capacityLimit = 4;
                }
            }
            $ni348 = app(FbMarketplaceNiWayan348Continuation::class);
            if ($property->id === 348 && (string) $seller === $ni348::SELLER && $ni348->receipt()) {
                $linkConflict = $linkConflict || !$ni348->continuationValid();
                if ($ni348->continuationValid()) {
                    $capacityLimit = 4;
                    // One exact owner-authorized extra slot; rejected C still counts.
                }
            }
            foreach ($c2n as $decision) {
                if ((string) $seller === $decision['definition']['seller_id']) {
                    $linkConflict = $linkConflict || !$decision['valid'];
                }
            }
            if (($c2n[FbMarketplaceC2nContinuation::EXTRA]['valid'] ?? false) && (string) $seller === FbMarketplaceC2nContinuation::NI) {
                $capacityLimit = 4;
            }
            if (($c2n[FbMarketplaceC2nContinuation::ALIAS]['valid'] ?? false) && (string) $seller === FbMarketplaceC2nContinuation::ERSA && isset($capacityHistory[FbMarketplaceC2nContinuation::ARCHIVE_ERSA], $capacityHistory[FbMarketplaceC2nContinuation::CANONICAL_ERSA])) {
                unset($capacityHistory[FbMarketplaceC2nContinuation::ARCHIVE_ERSA]);
                $legacyAliasCount++;
            }
            if ($ni342Extra && (string) $seller === FbMarketplaceNiWayan342ExtraSlot::SELLER) {
                $linkConflict = $linkConflict || !$ni342Extra['valid'];
                if ($ni342Extra['valid']) {
                    $capacityLimit = $ni342Extra['historical_ceiling'];
                }
            }
            $reconciledReservations = 0;
            if ($celuk288) {
                $linkConflict = $linkConflict || !$celuk288['valid'];
                if ($celuk288['valid']) {
                    foreach (FbMarketplaceCeluk288History::PAIRS as $pair288) {
                        if ((string) $seller === $pair288['seller'] && isset($capacityHistory[$pair288['archive_item']], $capacityHistory[$pair288['item']])) {
                            unset($capacityHistory[$pair288['archive_item']]);
                            $legacyAliasCount++;
                        }
                    }
                }
            }
            if ($celuk290) {
                $linkConflict = $linkConflict || !$celuk290['valid'];
                if ($celuk290['valid']) {
                    // Exact Ni6Aug identity and owner-deleted Pak20Aug; no generic reset.
                    $count290 = min($reservations, $celuk290['reconciled_reservations'][(string) $seller] ?? 0);
                    $reservations -= $count290;
                    $reconciledReservations += $count290;
                    $pair290 = FbMarketplaceCeluk290History::PAIRS['ersa_aug04'];
                    if ((string) $seller === FbMarketplaceCeluk290History::ERSA && isset($capacityHistory[$pair290['archive_item']], $capacityHistory[$pair290['item']])) {
                        unset($capacityHistory[$pair290['archive_item']]);
                        $legacyAliasCount++;
                    }
                }
            }
            if ($saba311) {
                $linkConflict = $linkConflict || !$saba311['valid'];
                if ($saba311['valid']) {
                    $count311 = min($reservations, $saba311['reconciled_reservations'][(string) $seller] ?? 0);
                    $reservations -= $count311;
                    $reconciledReservations += $count311;
                    $pair311 = FbMarketplaceSaba311History::PAIRS['ersa_aug22'];
                    if ((string) $seller === FbMarketplaceSaba311History::ERSA && isset($capacityHistory[$pair311['archive_item']], $capacityHistory[$pair311['item']])) {
                        unset($capacityHistory[$pair311['archive_item']]);
                        $legacyAliasCount++;
                    }
                }
            }
            if ($ukir270 && (string) $seller === FbMarketplaceUkir270Continuation::SELLER) {
                $linkConflict = $linkConflict || !$ukir270['valid'];
                if ($ukir270['valid']) {
                    $capacityLimit = $ukir270['historical_ceiling'];
                    if ($reservations > 0) {
                        $reservations--;
                        // Only the fingerprinted14August unresolved submission.
                        $reconciledReservations++;
                    }
                }
            }
            if ($property->id === 320 && (string) $seller === FbMarketplaceDarmasaba320Reservation::SELLER) {
                // Original1226 records a submission absent from the raw assigned/pending counter.
                // Count it conservatively; only the immutable owner receipt releases this one.
                $reservations++;
                $linkConflict = $linkConflict || !($darmasaba320['valid'] ?? false);
                if ($darmasaba320['valid'] ?? false) {
                    $reservations--;
                    $reconciledReservations++;
                }
            }
            if ($property->id === 326 && in_array((string) $seller, [FbMarketplaceSegara326History::PAK, FbMarketplaceSegara326History::NI], true)) {
                // These raw assigned/pending rows are absent from generic counters;
                // original evidence/owner decisions require exact reconciliation.
                $reservations++;
                $linkConflict = $linkConflict || !($segara326['valid'] ?? false);
                if ($segara326['valid'] ?? false) {
                    $reservations--;
                    $reconciledReservations++;
                    $original = FbMarketplaceSegara326History::ORIGINAL;
                    // A later real active/unknown/rejected record counts normally.
                    if ((string) $seller === FbMarketplaceSegara326History::PAK && ($capacityHistory[$original] ?? 'deleted') === 'deleted') {
                        if (isset($capacityHistory[$original])) {
                            unset($capacityHistory[$original]);
                            $ownerDeletedReleased++;
                        }
                    }
                }
            }
            if ($serongga162 && (string) $seller === FbMarketplaceSerongga162Reservation::SELLER) {
                $linkConflict = $linkConflict || !$serongga162['valid'];
                if ($serongga162['valid'] && $reservations > 0) {
                    // Exact owner-accepted July28 submission only; no archive/native mutation.
                    $reservations--;
                    $reconciledReservations++;
                }
            }
            if ($sinta161 && (string) $seller === FbMarketplaceSinta161Reservation::SELLER) {
                $linkConflict = $linkConflict || !$sinta161['valid'];
                if ($sinta161['valid'] && $reservations > 0) {
                    // Only the fingerprinted28July submission; raw unresolved history is preserved.
                    $reservations--;
                    $reconciledReservations++;
                }
            }
            if ($property->id === 147) {
                $kind147 = (string) $seller === FbMarketplaceBlahbatuh147History::NI ? 'ni' : ((string) $seller === FbMarketplaceBlahbatuh147History::PAK ? 'pak' : null);
                $decision147 = $kind147 ? $blah147[$kind147] ?? null : null;
                if ($decision147) {
                    $linkConflict = $linkConflict || !$decision147['valid'];
                    if ($decision147['valid'] && $kind147 === 'ni') {
                        foreach (FbMarketplaceBlahbatuh147History::PAIRS as $pair) {
                            if (isset($capacityHistory[$pair['archive_item']], $capacityHistory[$pair['item']])) {
                                unset($capacityHistory[$pair['archive_item']]);
                                $legacyAliasCount++;
                            }
                        }
                    } elseif ($decision147['valid'] && $kind147 === 'pak') {
                        if (isset($capacityHistory[FbMarketplaceBlahbatuh147History::PAK_ITEM])) {
                            unset($capacityHistory[FbMarketplaceBlahbatuh147History::PAK_ITEM]);
                            $ownerDeletedReleased++;
                        }
                        if ($reservations > 0) {
                            $reservations--;
                            // Only exact fingerprinted28July submission without URL.
                            $reconciledReservations++;
                        }
                    }
                }
            }
            if ($mandangan130 && (string) $seller === FbMarketplaceMandangan130Reservation::SELLER) {
                $linkConflict = $linkConflict || !$mandangan130['valid'];
                if ($mandangan130['valid'] && $reservations > 0) {
                    // Only the fingerprinted14August reservation; raw unresolved history stays intact.
                    $reservations--;
                    $reconciledReservations++;
                }
            }
            if ($beng278 && in_array((string) $seller, [\App\Support\RuntimePolicy::text('extension.texts.T_2bf8f65a834ff048ae427888'), \App\Support\RuntimePolicy::text('extension.texts.T_a585346414eebd5e11452848')], true)) {
                $linkConflict = $linkConflict || !$beng278['valid'];
                if ($beng278['valid']) {
                    foreach (FbMarketplaceBeng278History::PAIRS as $pair) {
                        if ($pair['seller'] !== (string) $seller || !isset($capacityHistory[$pair['canonical_item']])) {
                            continue;
                        }
                        if (isset($pair['archive_item'], $capacityHistory[$pair['archive_item']])) {
                            unset($capacityHistory[$pair['archive_item']]);
                            $legacyAliasCount++;
                        } elseif (!isset($pair['archive_item']) && $reservations > 0) {
                            $reservations--;
                            // Only the fingerprinted20August submission, not other reservations.
                            $reconciledReservations++;
                        }
                    }
                }
            }
            if ($mengwi279 && (string) $seller === FbMarketplaceMengwi279History::SELLER) {
                $linkConflict = $linkConflict || !$mengwi279['valid'];
                if ($mengwi279['valid'] && isset($capacityHistory[FbMarketplaceMengwi279History::ITEM]) && $reservations > 0) {
                    $reservations--;
                    // Only the fingerprinted July26 assignment, not September or another reservation.
                    $reconciledReservations++;
                }
            }
            if ($ni282 && (string) $seller === FbMarketplaceNi282ReservationDeletion::SELLER) {
                $linkConflict = $linkConflict || !$ni282['valid'];
                if ($ni282['valid'] && $reservations > 0) {
                    $reservations--;
                    // Only the fingerprinted, owner-reported deleted 14 August submission.
                    $reconciledReservations++;
                }
            }
            if (($kutuh305['valid'] ?? false) && (string) $seller === FbMarketplaceKutuh305Decisions::PAKYAN && $reservations > 0) {
                // Only the fingerprinted URL-less21August row is owner-waived.
                // Preserve its raw rejected archive and all other reservations.
                $reservations--;
                $reconciledReservations = 1;
            }
            if ($legacyAlias && (string) $seller === $legacyAliasService::PAIR['seller_id']) {
                $linkConflict = $linkConflict || !$legacyAlias['valid'];
                if ($legacyAlias['valid'] && isset($capacityHistory[$legacyAlias['pair']['archive_item']], $capacityHistory[$legacyAlias['pair']['canonical_item']])) {
                    unset($capacityHistory[$legacyAlias['pair']['archive_item']]);
                    $legacyAliasCount = 1;
                    // Raw archive/history and approved counts remain unchanged.
                }
            }
            if ($ni275Policy && (string) $seller === FbMarketplaceNiWayan275Continuation::SELLER) {
                $linkConflict = $linkConflict || !$ni275Policy['valid'];
                if ($ni275Policy['valid']) {
                    $july = FbMarketplaceNiWayan275Continuation::PAIRS['july'];
                    if (isset($capacityHistory[$july['archive_item']], $capacityHistory[$july['canonical_item']])) {
                        unset($capacityHistory[$july['archive_item']]);
                        $legacyAliasCount++;
                    }
                    // Only the exact signed Aug20 URL-less assignment is linked;
                    // retain the raw archive and any other unresolved reservations.
                    if ($reservations > 0 && isset($capacityHistory[FbMarketplaceNiWayan275Continuation::PAIRS['august']['canonical_item']])) {
                        $reservations--;
                        $reconciledReservations = 1;
                    }
                    $capacityLimit = $ni275Policy['historical_ceiling'];
                }
            }
            if ($property->id === 276 && (string) $seller === FbMarketplaceBeng276ExtraSlot::SELLER) {
                if ($ni276Alias) {
                    $linkConflict = $linkConflict || !$ni276Alias['valid'];
                    if ($ni276Alias['valid'] && isset($capacityHistory[$ni276Alias['pair']['archive_item']], $capacityHistory[$ni276Alias['pair']['canonical_item']])) {
                        unset($capacityHistory[$ni276Alias['pair']['archive_item']]);
                        $legacyAliasCount++;
                    }
                }
                if ($ni276Extra) {
                    $linkConflict = $linkConflict || !$ni276Extra['valid'];
                    if ($ni276Extra['valid']) {
                        $capacityLimit = 4;
                    }
                }
            }
            $barrier = count(array_filter($capacityHistory, function ($status, $item) use ($offers, $seller, $property) {
                if ($property->id === 302 && app(FbMarketplaceRenon302Continuation::class)->permitsPreservedRejection((string) $seller, 302, (string) $item, $status)) {
                    return false;
                }
                if (app(FbMarketplaceErsa349Continuation::class)->permitsPreservedRejection((string) $seller, (int) $property->id, (string) $item, $status)) {
                    return false;
                }
                if (app(FbMarketplaceErsa351Continuation::class)->permitsPreservedRejection((string) $seller, (int) $property->id, (string) $item, $status)) {
                    return false;
                }
                if (app(FbMarketplaceErsa355Continuation::class)->permitsPreservedRejection((string) $seller, (int) $property->id, (string) $item, $status)) {
                    return false;
                }
                if (app(FbMarketplaceErsa356Continuation::class)->permitsPreservedRejection((string) $seller, (int) $property->id, (string) $item, $status)) {
                    return false;
                }
                if (app(FbMarketplaceNiWayan348Continuation::class)->permitsPreservedRejection((string) $seller, (int) $property->id, (string) $item, $status)) {
                    return false;
                }
                if (app(FbMarketplaceNiWayan342Deletion::class)->permitsPreservedRejection((string) $seller, (int) $property->id, (string) $item, $status)) {
                    return false;
                }
                return in_array($status, ['rejected', 'unknown'], true) || $status === 'under_review' && !$this->confirmedPending($offers->firstWhere('item_id', (string) $item));
            }, ARRAY_FILTER_USE_BOTH)) > 0;
            // This exception can never become a third replacement if C disappears
            // or changes: preserve its counted rejected slot, otherwise fail closed.
            if ($property->id === 342 && (string) $seller === \App\Support\RuntimePolicy::text('extension.texts.T_a585346414eebd5e11452848') && app(FbMarketplaceNiWayan342Deletion::class)->receipt() && !app(FbMarketplaceNiWayan342Deletion::class)->permitsPreservedRejection((string) $seller, 342, \App\Support\RuntimePolicy::text('extension.texts.T_8d6f120ef22ade48341dd435'), $capacityHistory[\App\Support\RuntimePolicy::text('extension.texts.T_8d6f120ef22ade48341dd435')] ?? 'missing')) {
                $barrier = true;
            }
            $holds = $this->cutover()['legacy_possible_property_holds'] ?? [];
            if ($renon302 && (string) $seller === FbMarketplaceRenon302Continuation::SELLER && ($capacityHistory[FbMarketplaceRenon302Continuation::REJECTED] ?? null) !== 'rejected') {
                $barrier = true;
                // Missing/changed C must never become additional capacity.
            }
            if ($ersa349 && (string) $seller === FbMarketplaceErsa349Continuation::SELLER && ($capacityHistory[FbMarketplaceErsa349Continuation::REJECTED] ?? null) !== 'rejected') {
                $barrier = true;
                // Never turn missing/changed waived history into extra capacity.
            }
            if ($ersa351 && (string) $seller === FbMarketplaceErsa351Continuation::SELLER && ($capacityHistory[FbMarketplaceErsa351Continuation::REJECTED] ?? null) !== 'rejected') {
                $barrier = true;
            }
            if ($ersa355 && (string) $seller === FbMarketplaceErsa355Continuation::SELLER && ($capacityHistory[FbMarketplaceErsa355Continuation::REJECTED] ?? null) !== 'rejected') {
                $barrier = true;
            }
            if ($ersa356 && (string) $seller === FbMarketplaceErsa356Continuation::SELLER && ($capacityHistory[FbMarketplaceErsa356Continuation::REJECTED] ?? null) !== 'rejected') {
                $barrier = true;
                // Missing/changed old history never becomes another free slot.
            }
            if ($property->id === 348 && (string) $seller === $ni348::SELLER && $ni348->receipt() && !$ni348->permitsPreservedRejection((string) $seller, 348, $ni348::REJECTED_C, $capacityHistory[$ni348::REJECTED_C] ?? 'missing')) {
                $barrier = true;
                // A missing/changed C never turns into another free slot.
            }
            $this->mappingHoldsWaived ??= app(FbMarketplaceInternalHoldRelease::class)->mappingHoldsWaived($holds);
            $legacyHoldCount = $this->mappingHoldsWaived ? 0 : count($holds[$seller][(string) $property->id] ?? []);
            $remaining = max(0, min(self::TARGET - $approved, $capacityLimit - count($capacityHistory) - $reservations));
            $uploadSlots = $property->status === 'Published' && !$property->trashed() && !$property->hide_price && $this->imported() && !$linkConflict && !$barrier && $legacyHoldCount === 0 && $reservations === 0 ? $remaining : 0;
            $result[] = ['seller_id' => (string) $seller, 'name' => $profile['facebookName'], 'chrome' => $profile['chromeProfile'], 'approved' => $approved, 'target' => self::TARGET, 'recorded' => count($history), 'native_recorded' => $offers->count(), 'capacity_used' => count($capacityHistory), 'owner_deleted_released' => $ownerDeletedReleased, 'linked_group_references' => count($linkedReferences), 'reference_link_conflict' => $linkConflict, 'linked_legacy_aliases' => $legacyAliasCount, 'historical_capacity_limit' => $capacityLimit, 'reconciled_legacy_reservations' => $reconciledReservations, 'remaining_slots' => $remaining, 'upload_slots' => $uploadSlots, 'reservations' => $reservations, 'pending' => count(array_filter($history, fn($status) => $status === 'under_review')), 'daily_used' => $this->dailyUsed((string) $seller), 'legacy_holds' => $legacyHoldCount, 'next' => !$this->imported() ? 'Impor histori dahulu — jangan posting.' : ($linkConflict ? 'Receipt reference link berubah/terproteksi; rekonsiliasi bukti, jangan repost.' : ($approved >= self::TARGET ? 'Target tercapai; legacy >3 dipertahankan.' : ($legacyHoldCount > 0 ? 'Kemungkinan terkait ' . $legacyHoldCount . ' legacy hold; jangan upload baru atau menebak mapping.' : ($reservations > 0 ? 'Reservasi/submission arsip belum terkonfirmasi; rekonsiliasi histori dahulu, jangan repost.' : ($barrier ? 'Verifikasi/pulihkan offer review/rejected/unknown yang belum terkonfirmasi; jangan repost.' : (count($capacityHistory) >= $capacityLimit ? 'Verifikasi/pulihkan offer yang sudah ada; jangan repost.' : 'Lengkapi slot terverifikasi tersisa (' . $uploadSlots . ') tanpa menunggu approval varian sebelumnya; simpan/readback setiap submit, jangan repost. Cek live owner, histori dan seluruh hold; tanpa batas upload harian internal.'))))))];
        }
        return $result;
    }
    /** Known pending is not approval, but need not serialize the review queue.
     * Imported/incomplete/stale rows cannot turn an uncertain action into permission. */
    private function confirmedPending(?FbMarketplaceListing $listing): bool
    {
        if (!$listing || $listing->legacy || $listing->protected || !$listing->submitted_at || !$listing->observed_at || $listing->submitted_at->isFuture() || $listing->observed_at->isFuture() || $listing->observed_at->lt($listing->submitted_at) || $listing->observed_at->lt(now()->subDay()) || mb_strlen(trim($listing->evidence ?? '')) < 20) {
            return false;
        }
        try {
            if ($this->itemId($listing->url) !== $listing->item_id) {
                return false;
            }
        } catch (ValidationException) {
            return false;
        }
        // A newer pending label cannot conceal an unresolved rejection/uncertain
        // action. Only a real verified-active event resolves that earlier barrier.
        foreach (DB::table('fb_marketplace_listing_events')->where('listing_id', $listing->id)->orderByDesc('id')->cursor() as $event) {
            foreach (['after', 'before'] as $key) {
                $state = json_decode($event->{$key} ?? 'null', true);
                if (($state['status'] ?? null) === 'active' && ($state['approval_verified'] ?? false)) {
                    return true;
                }
                if (in_array($state['status'] ?? null, ['rejected', 'unknown'], true)) {
                    return false;
                }
            }
        }
        return true;
    }
    private function assignmentHistory(): array
    {
        if ($this->assignmentHistory !== null) {
            return $this->assignmentHistory;
        }
        $this->assignmentHistory = [];
        $accounts = [];
        foreach ($this->profiles() as $seller => $profile) {
            foreach ([$profile['account'], ...$profile['aliases'] ?? []] as $name) {
                $accounts[$name] = (string) $seller;
            }
        }
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->first()?->payload ?? [];
        foreach ($archive['assignments'] ?? [] as $row) {
            if (!is_array($row) || !isset($accounts[$row['account'] ?? ''], $row['property_id'])) {
                continue;
            }
            $url = $row['marketplace_url'] ?? $row['url'] ?? '';
            if (!is_string($url) || !preg_match('~^https://(?:www\.|web\.|m\.)?facebook\.com/marketplace/item/([1-9][0-9]*)/?(?:\?[^#]*)?(?:#.*)?$~', $url, $match)) {
                if (($row['status'] ?? '') === 'published' || filled($row['submission_attempted_at'] ?? null)) {
                    $seller = $accounts[$row['account']];
                    $this->assignmentReservations[$seller][$row['property_id']] = ($this->assignmentReservations[$seller][$row['property_id']] ?? 0) + 1;
                }
                continue;
                // Retain uncertainty separately; never fabricate a Marketplace ID/publication.
            }
            $status = match ($row['approval_status'] ?? '') {
                'approved' => 'active',
                'rejected' => 'rejected',
                'under_review' => 'under_review',
                default => 'unknown',
            };
            $seller = $accounts[$row['account']];
            $old = $this->assignmentHistory[$seller][$row['property_id']][$match[1]] ?? null;
            // Conflicting historical aliases fail conservatively, without guessing dates.
            $this->assignmentHistory[$seller][$row['property_id']][$match[1]] = $old && $old !== $status ? 'unknown' : $status;
        }
        return $this->assignmentHistory;
    }
    private function cutover(): array
    {
        return $this->cutover ??= RecurringIssueState::where('key', self::IMPORT_KEY)->first()?->payload ?? [];
    }
    private function time(string $value): CarbonImmutable
    {
        // Laravel's timestamp columns store app-local wall time, not an ISO offset.
        return CarbonImmutable::parse($value)->setTimezone(config('app.timezone'));
    }
    public function dailyUsed(string $seller): int
    {
        $start = CarbonImmutable::now('Asia/Makassar')->startOfDay()->setTimezone(config('app.timezone'));
        return $this->dailyCounts[$seller] ??= FbMarketplaceListing::where('seller_id', $seller)->where(fn($q) => $q->where('submitted_at', '>=', $start)->orWhere(fn($q) => $q->whereNull('submitted_at')->where('legacy', false)->where('created_at', '>=', $start)))->count();
    }
}
