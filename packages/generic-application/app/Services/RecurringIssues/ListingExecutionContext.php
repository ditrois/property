<?php

namespace App\Services\RecurringIssues;

use App\Models\Property;
use App\Models\RecurringIssueRun;
use App\Models\RecurringIssueState;
use App\Services\FbMarketplaceWorkflow;
use Carbon\CarbonImmutable;
/** A compact handoff plus a private detailed worklist; never an approval signal. */
class ListingExecutionContext
{
    use \App\RuntimeConfig\Generated\C_cf7e09875b0f99550f3db01a;
    public function append(array $task, CarbonImmutable $due, string $body): string
    {
        if (!isset(self::TASKS[$task['id'] ?? ''])) {
            return $body;
        }
        if ($task['id'] === MarketplaceRenewalQueue::TASK) {
            $url = route('listing-execution-context', ['task' => $task['id'], 'occurrence' => $due->utc()->toIso8601String()]);
            return $body . "\n\n<!-- " . MarketplaceAuditRegister::VERSION . " -->\n" . "## Konteks renewal saja\n\n" . '- [Receipt queue & keputusan generator (Admin)](' . $url . "). Data historis bukan status live.\n" . '- Buka dashboard tiga profil; Renew / Perbarui semua kontrol enabled sampai queue kosong dan dashboard direload menunjukkan 0. Tidak perlu audit seluruh inventory, sumber, caption, media, approval atau spreadsheet.';
        }
        if ($task['id'] === 'property.marketplace-title-updates') {
            $url = route('listing-execution-context', ['task' => $task['id'], 'occurrence' => $due->utc()->toIso8601String()]);
            return $body . "\n\n<!-- " . MarketplaceAuditRegister::VERSION . " -->\n## Konteks update saja\n\n" . '- [Buka konteks eksekusi privat (Admin)](' . $url . "). Baca antrean perubahan terkini, bukan audit ulang seluruh inventory atau spreadsheet.\n" . "- Jangan mengulang Save/Upload/Post setelah timeout; rekonsiliasi exact key dahulu.\n" . '- Hanya exact offer yang berubah; pertahankan skips/holds dan histori. Tidak ada posting baru, renew, penghapusan permanen atau writer Facebook otomatis.';
        }
        $context = $this->manifest($task['id'], $due, false);
        $url = route('listing-execution-context', ['task' => $task['id'], 'occurrence' => $due->utc()->toIso8601String()]);
        $lines = ['', '<!-- ' . MarketplaceAuditRegister::VERSION . ' -->', '## Lanjutkan dari register terverifikasi', '', '- Worklist privat, snapshot/hash dan hasil terdahulu: [Buka konteks eksekusi](' . $url . '). Login Admin diperlukan; jangan menyalin data privat ke komentar.', '- Task/occurrence: `' . $task['id'] . '` / `' . $due->utc()->toIso8601String() . '`. Resume hanya action key yang sama; hasil task lain bukan penyelesaian task ini.', '- Register adalah bukti historis, bukan status live atau approval. Verifikasi exact akun, item/ad/lot dan sumber saat tindakan. Kode judul hanya petunjuk, bukan bukti identitas.', '- Jangan mengulang Save/Upload/Post setelah timeout. Periksa checkpoint dan exact URL/history dahulu. Lanjutkan hanya sisa yang belum terverifikasi.', \App\Support\RuntimePolicy::text('extension.texts.T_3d2a74eb7685696de4e9d2c6')];
        foreach ($context['profiles'] as $p) {
            $lines[] = '- ' . $p['account'] . ': ' . ($p['candidate_count'] ?? 0) . ' observasi; ' . count($p['offers'] ?? []) . ' mapping historis; ' . count($p['unmatched_offer_urls'] ?? []) . ' properti belum cocok; ' . count($p['non_property_offer_urls'] ?? []) . ' nonproperti. Verifikasi ' . $p['verified_at'] . '; ' . ($p['fresh'] ? '≤24 jam' : 'stale/belum lengkap — refresh owner inventory') . '.';
            if ($p['planning_holds'] ?? []) {
                $lines[] = '- ' . $p['account'] . ': ' . count($p['planning_holds']) . ' exact legacy planning holds. Semua possible_property_ids dikecualikan dari reservasi baru; kandidat lain wajib reviewed_unrelated_properties dengan hash sumber saat ini untuk setiap hold. Sumber baru/berubah ditahan sampai review, bukan dianggap aman dari ketiadaan. Ini bukan mapping, approval, tanggal upload atau status baru. Pertahankan skips, bukti asli, freshness dan kedua batas tiga.';
            }
        }
        if ($context['profiles'] === [] && in_array($context['family'], ['regular', 'products'], true)) {
            $lines[] = '- Belum ada register owner terverifikasi di web. Impor audit melalui Scheduler Issue; jangan menyamakan Sheet/issue closed dengan inventaris posting siap.';
        }
        if ($context['family'] === 'rumah123') {
            $lines[] = '- Rumah123: [register Admin](' . url('/dashboard/rumah123-inventory') . ') dan [ekspor privat](' . route('rumah123-inventory-export') . ') memakai exact agent ID + ad ID, terpisah dari ledger Facebook. Versi ' . $context['rumah123_register']['version'] . '; ' . $context['rumah123_register']['count'] . ' iklan historis; hash `' . $context['rumah123_register']['register_version'] . '`.';
            $lines[] = '- Rekonsiliasi hanya row Rumah123 yang berubah by agent ID + ad ID; catat hash handoff row tersebut, jangan restamp hash/timestamp row untouched. Pertahankan history, unmatched, draft, pengecualian estimasi/kategori dan upload batch. Bukan sync dua arah otomatis; baca balik kedua sisi. Jangan mengubah tab Facebook.';
            $lines[] = '- Mapping historis bukan status live/Tayang. Untuk task update mingguan, terima histori sesuai keputusan owner; jangan audit ulang iklan unchanged. Untuk upload baru, cari exact property/ad/batch dahulu; timeout wajib readback, bukan upload ulang. Tayang + public readback tetap wajib sebelum marker upload; tidak boleh menebak ad ID dari kode Facebook.';
            if ($task['id'] === 'property.rumah123-upload') {
                $lines[] = '<!-- ' . Rumah123UploadGuidance::VERSION . ' -->';
                $lines[] = '- Wajib sebelum upload task selesai: ' . Rumah123UploadGuidance::AUTO_EXTENSION;
            }
            if ($task['id'] === 'property.recurring-issue-review-rumah123') {
                $lines[] = '- Delta judul/harga: `' . $context['rumah123_review_worklist']['version'] . '`, ' . $context['rumah123_review_worklist']['actionable_count'] . ' exact ad berubah. Guard `' . Rumah123TitlePriceSync::REACTIVATION_GUARD . '`: Tunda dengan delta/baseline hilang harus dikoreksi saat paused dan simpan reactivation_preflight terpisah SEBELUM eligible_for_tayangkan=true/bulk Tayangkan. Setelah reaktivasi, actual renewal_result + title_price_result owner/publik wajib bila preflight diperlukan; baru baseline maju. Native Perpanjang Otomatis memakai Masa Tayang <14 hari. Verifikasi tiap hasil; bukan semua Tunda harus nol. Sold/Cancel/draft/unmatched/renewal hold tetap. Tidak ada full audit klaim/media, repost, paid add-on atau fabricated success.';
                $lines[] = '- Guard `' . Rumah123Register::EVIDENCE_GUARD . '` / `' . Rumah123TitlePriceSync::TYPE_GUARD . '`: renewal_hold baru disimpan dengan history dan memblokir receipt pada import yang sama; field kosong/hilang tidak melepaskan hold. Readback harus setelah perubahan sumber terkait, bukan bukti lama dengan hash baru. Jenis jual/sewa masuk delta; anchor schema lama bukan verifikasi dan tidak boleh direset.';
                $lines[] = '- Guard `' . Rumah123PriceReadback::VERSION . '` / `' . Rumah123Renewal::RECEIPT_GUARD . '`: harga owner dan publik wajib ekuivalen dengan current source setelah konversi unit; periode sewa harus eksplisit dan sama. Format ambigu/mismatch tetap pending. Receipt reaktivasi wajib mengikuti inactive observation terakhir, bukan siklus lama. Register tersimpan hanya setelah transaksi dan hash intended = readback; gagal/timeout → input dipertahankan, periksa hasil sebelum retry.';
            }
        }
        $lines[] = '- Selesai hanya sesuai definisi task ini. Unmatched/kendala audit tidak menyelesaikan publikasi, approval, Tayang, distribusi atau penghapusan pada task lain.';
        if (in_array($context['family'], ['regular', 'products'], true)) {
            $lines[] = '<!-- marketplace-approval-follow-up-v1 -->';
            $lines[] = '- Follow-up approval → ledger → spreadsheet: ' . $context['approval_follow_up']['count'] . ' assignment perlu rekonsiliasi status. Baca `approval_follow_up` pada worklist privat, termasuk issue lama/closed. Ini antrean read-only, bukan instruksi Post atau bukti approved; permanent skips/accepted exceptions tetap untouched. Jangan repost, membuat varian/reservasi pengganti, atau mengaktifkan creator paused.';
            $lines[] = '- Buka exact URL pada owner terverifikasi; review/rejected/removed/draft/uncertain bukan approved. Badge Stok Ada, waktu berlalu, issue closed atau nol under_review bukan bukti. Approved/active memerlukan owner tanpa notice review/rejection + exact URL buyer dari akun berbeda terverifikasi, seller/item/detail sama dan Message/Kirim pesan tersedia; jangan kirim pesan. Buyer dibatasi → hold/unconfirmed. Properti harus tetap Published; nonproperti memakai sumber/stock produknya sendiri.';
            $lines[] = '- Update hanya exact row ledger web marketplace-properties berdasarkan akun + reservasi/properti/varian + item ID, status aktual dan waktu owner/buyer asli. Pertahankan submission timestamp, review history, sumber/media, assignments, skips dan exceptions; jangan mengarang approval_at. Save lewat Admin version/lock guard lalu reload/ekspor dan baca balik. Timeout/stale → reconcile exact URL/key dahulu, tanpa Save/Post ulang.';
            $lines[] = '- Ledger besar: gunakan editor file privat ' . MarketplaceLedgerEditor::VERSION . \App\Support\RuntimePolicy::text('extension.texts.T_1e610f7dd74d6cc22ddccedb');
            $lines[] = \App\Support\RuntimePolicy::text('extension.texts.T_a25eaa494be5a4badb2194dc');
            $lines[] = '- Cari seller/item dan alias URL sebelum upsert agar retry tidak menambah row duplikat. Verifikasi source/code, judul/status, lokasi, harga/basis dan waktu WITA aktual; nonproperti tanpa kode properti. Pertahankan original title/history, kolom non-target dan Q:U renewal. Baca balik ledger + range Sheet dan deduplikasi, baru update summary/komentar bukti WITA. Gagal salah satu sisi tetap pending handoff; review/rejected/Sold/out-of-stock bukan row aktif baru. Tidak ada Facebook writer atau sinkronisasi otomatis dari generator ini.';
        }
        return $body . "\n" . implode("\n", $lines);
    }
    public function manifest(string $task, CarbonImmutable $due, bool $details = true): array
    {
        abort_unless(isset(self::TASKS[$task]), 404);
        if ($task === MarketplaceRenewalQueue::TASK) {
            return ['version' => MarketplaceRenewalQueue::VERSION, 'task_id' => $task, 'occurrence' => $due->utc()->toIso8601String(), 'family' => 'renewal', 'read_only' => true, 'generated_at' => now()->toIso8601String(), 'requires_live_preflight' => true, 'profiles' => MarketplaceRenewalQueue::PROFILES, 'generation_decision' => app(MarketplaceRenewalQueue::class)->generationDecision($due), 'scope' => 'dashboard_renew_all_until_zero_content_checks_elsewhere', 'no_spreadsheet' => true, 'no_content_audit' => true, 'no_facebook_writer' => true, 'runbook' => \App\Support\RuntimePolicy::text('extension.texts.T_44e0b7aee2fc6d94f596180c')];
        }
        $family = self::TASKS[$task];
        $key = $family === 'auction' ? 'marketplace-lelang' : 'marketplace-properties';
        $ledger = RecurringIssueState::where('key', $key)->first()?->payload ?? [];
        $profiles = in_array($family, ['regular', 'products'], true) ? $ledger['marketplace_inventory']['profiles'] ?? [] : [];
        $register = app(MarketplaceAuditRegister::class);
        $properties = $details ? Property::withTrashed()->with('marketplaceCode')->whereIn('id', collect($profiles)->flatMap(fn($p) => array_column($p['offers'], 'property_id'))->unique())->get()->keyBy('id') : collect();
        foreach ($profiles as &$profile) {
            $verified = CarbonImmutable::parse($profile['verified_at']);
            $profile['fresh'] = ($profile['complete'] ?? false) && !$verified->isFuture() && $verified->gte(now()->subDay());
            if (!$details) {
                unset($profile['audit_observations']);
                continue;
            }
            foreach ($profile['offers'] as &$offer) {
                $p = $properties->get($offer['property_id']);
                $offer['canonical_status_now'] = $p?->status;
                $offer['source_changed'] = !$p || $p->trashed() || !isset($offer['source_hash']) || $offer['source_hash'] !== $register->hash($register->currentSnapshot($p));
                $planningHold = collect($profile['planning_holds'] ?? [])->first(fn($hold) => $register->itemId($hold['marketplace_url']) === $register->itemId($offer['marketplace_url']));
                $offer['requires_live_owner_read'] = $planningHold === null;
                $offer['next_check'] = $offer['source_changed'] ? 'refresh_source_and_reconfirm_mapping' : (str_contains($task, 'weekly-marketplace-maintenance') ? 'verify_availability_then_codes_prices_locations_warnings_and_renew_last' : (str_contains($task, 'duplicate') ? 'verify_current_warning_and_prior_recovery' : (str_contains($task, 'audit-tasks') ? 'verify_availability_against_canonical_status' : (str_contains($task, 'title-updates') ? 'verify_exact_title_suffix_only' : (str_contains($task, 'weekly-marketplace-inventory-locations') ? 'reconcile_sheet_inventory_and_verify_location' : (str_contains($task, 'weekly-marketplace-renewals') ? 'verify_live_availability_accuracy_and_official_renew_eligibility' : 'verify_capacity_variant_cover_and_reservation'))))));
                if ($planningHold !== null) {
                    $offer['new_reservation_hold'] = $planningHold;
                    $offer['next_check'] = 'preserve_scoped_legacy_hold_no_new_reservation';
                }
                $offer['action_key_prefix'] = hash('sha256', $task . '|' . $due->utc()->toIso8601String() . '|' . $profile['facebook_url'] . '|' . $register->itemId($offer['marketplace_url']));
            }
            unset($offer);
        }
        unset($profile);
        $priorTaskIds = $task === 'property.recurring-issue-review-rumah123' ? [$task, \App\Support\RuntimePolicy::text('extension.texts.T_ee085accc07a288ff0529d0f')] : [$task];
        $priorIssues = $details ? RecurringIssueRun::whereIn('task_id', $priorTaskIds)->whereNotNull('issue_url')->orderByDesc('occurrence_at')->limit(20)->get(['task_id', 'scope', 'occurrence_at', 'status', 'issue_url'])->toArray() : [];
        $sourceMarkers = $details && $family === 'rumah123' ? Property::withTrashed()->whereNotNull('posted_on_rumah123_at')->orderBy('id')->get(['id', 'title', 'status', 'posted_on_rumah123_at', 'deleted_at'])->map(fn($p) => ['property_id' => $p->id, 'title' => $p->title, 'canonical_status_now' => $p->status, 'deleted' => $p->trashed(), 'source_marker_at' => $p->posted_on_rumah123_at?->toIso8601String(), 'requires_exact_ad_mapping' => true, 'requires_live_tayang_and_public_readback' => true])->all() : [];
        $assignments = $details && $family === 'auction' ? $ledger['assignments'] ?? [] : [];
        // Do not scope follow-up to this occurrence or to open GitHub issues:
        // a verified submission can close while Facebook review is still pending.
        $approvalFollowUp = in_array($family, ['regular', 'products'], true) ? array_values(array_filter($ledger['assignments'] ?? [], fn($a) => ($a['approval_status'] ?? null) === 'under_review' || ($a['status'] ?? null) === 'published' && in_array($a['approval_status'] ?? 'pending', ['pending', 'unconfirmed'], true))) : [];
        $rumah123 = $family === 'rumah123' ? app(Rumah123Register::class)->manifest() : null;
        return ['version' => MarketplaceAuditRegister::VERSION, 'task_id' => $task, 'occurrence' => $due->utc()->toIso8601String(), 'generated_at' => now()->toIso8601String(), 'family' => $family, 'read_only' => true, 'ledger_version' => hash('sha256', json_encode($ledger)), 'profiles' => $profiles, 'requires_live_preflight' => true, 'historical_assignments' => $assignments, 'unresolved_assignments' => array_values(array_filter($assignments, fn($a) => ($a['approval_status'] ?? null) === 'under_review' || in_array($a['status'] ?? null, ['assigned', 'pending'], true))), 'approval_follow_up' => ['version' => 'marketplace-approval-follow-up-v1', 'read_only' => true, 'count' => count($approvalFollowUp), 'assignments' => $details ? $approvalFollowUp : [], 'requires_live_owner_and_buyer_read' => true, 'no_repost' => true], 'cleanup_dispositions' => array_values(array_filter($assignments, fn($a) => isset($a['cleanup_disposition']))), 'prior_generated_issues' => $priorIssues, 'rumah123_source_markers' => $sourceMarkers, 'rumah123_register' => $rumah123 ? ['version' => $rumah123['version'], 'register_version' => $rumah123['register_version'], 'count' => count($rumah123['listings']), 'coverage' => $rumah123['coverage'], 'listings' => $details ? $rumah123['listings'] : []] : null, 'rumah123_review_worklist' => $rumah123 ? app(Rumah123Register::class)->reviewWorklist($rumah123, $details) : null, 'rumah123_renewal_worklist' => $rumah123 ? app(Rumah123Renewal::class)->worklist($rumah123, $details) : null, 'rumah123_upload_policy' => $task === 'property.rumah123-upload' ? Rumah123UploadGuidance::manifest() : null, 'rumah123_generation_decision' => $task === 'property.recurring-issue-review-rumah123' ? app(Rumah123TitlePriceSync::class)->generationDecision($rumah123, $due) : null, 'fb_marketplace_update_generation_decision' => $task === 'property.marketplace-title-updates' ? app(FbMarketplaceWorkflow::class)->updateIssueDecision() : null, 'platform_identity_rule' => $family === 'rumah123' ? 'Exact Rumah123 agent/ad/batch ID in its separate evidence register; historical mapping is not current Tayang, approval or source verification. Facebook codes are not ad IDs.' : ($family === 'auction' ? 'Exact auction account/lot/assignment/item; fresh source sync and seven-day eligibility cutoff. Preserve keep_out_of_stock decisions.' : 'Exact canonical Facebook seller and item ID; no promotion target IDs.'), 'runbook' => \App\Support\RuntimePolicy::text('extension.texts.T_398770caac293687d0cb4c7f')];
    }
}
