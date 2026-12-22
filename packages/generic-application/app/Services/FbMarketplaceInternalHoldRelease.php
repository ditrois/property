<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\RecurringIssueState;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
/** A scoped owner waiver, not a mapping, factual correction or Facebook approval. */
class FbMarketplaceInternalHoldRelease
{
    use \App\RuntimeConfig\Generated\C_13dde284c3d93a957924d424;
    public function receipt(): ?array
    {
        return RecurringIssueState::where('key', self::KEY)->first()?->payload;
    }
    private function hash(array $value): string
    {
        return app(FbMarketplaceHistoricalBaselines::class)->hash($value);
    }
    private function preservedException(array $payload): bool
    {
        if (!empty($payload['permanent_skip']) || !empty($payload['accepted_exception']) || !empty($payload['owner_retained_hold']) || !empty($payload['accepted_existing_offer_resolution'])) {
            return true;
        }
        foreach ($payload as $value) {
            if (is_array($value) && $this->preservedException($value)) {
                return true;
            }
        }
        return false;
    }
    private function preservedItem(FbMarketplaceListing $listing): bool
    {
        // Defense in depth for explicit exact-item decisions, independent of imported flags.
        return $listing->seller_id === \App\Support\RuntimePolicy::text('extension.texts.T_a585346414eebd5e11452848') && in_array($listing->item_id, [\App\Support\RuntimePolicy::text('extension.texts.T_ae2469ba9b38c81f45d6810a'), \App\Support\RuntimePolicy::text('extension.texts.T_cb072383911660d1ce58d364'), \App\Support\RuntimePolicy::text('extension.texts.T_ac4c901d0d3899df4e332e7c'), \App\Support\RuntimePolicy::text('extension.texts.T_9c60824c8f4bccf59cb6fb44'), \App\Support\RuntimePolicy::text('extension.texts.T_e4beabcbf59effa6f15cf41c'), \App\Support\RuntimePolicy::text('extension.texts.T_19169761aee8455befc3f521'), \App\Support\RuntimePolicy::text('extension.texts.T_4ef0bf12f1d25dad6d0e7f14'), \App\Support\RuntimePolicy::text('extension.texts.T_412471c91d68a972268f4a44'), \App\Support\RuntimePolicy::text('extension.texts.T_2eb87b26d76d2883a3b562e6'), \App\Support\RuntimePolicy::text('extension.texts.T_29aa88d8af8bb2df6c655ab7')], true) || $listing->seller_id === \App\Support\RuntimePolicy::text('extension.texts.T_2bf8f65a834ff048ae427888') && in_array($listing->item_id, [\App\Support\RuntimePolicy::text('extension.texts.T_f64cb41b8450c9566f38a7b5'), \App\Support\RuntimePolicy::text('extension.texts.T_c2929db55b177839ea96e6d8')], true) || $this->preservedException($listing->legacy_payload ?? []);
    }
    private function internalHold(FbMarketplaceListing $listing): bool
    {
        $payload = $listing->legacy_payload ?? [];
        return str_starts_with(collect($payload['maintenance_history'] ?? [])->last()['outcome'] ?? '', 'held_') || !empty($payload['_web_native_context']['planning_holds']);
    }
    private function preservedRow(array $row, bool $released): array
    {
        return $released ? array_diff_key($row, array_flip(['protected', 'version', 'updated_at'])) : $row;
    }
    public function preview(): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return $this->plan();
    }
    private function plan(bool $locked = false): array
    {
        $states = RecurringIssueState::whereIn('key', [FbMarketplaceWorkflow::IMPORT_KEY, 'marketplace-properties'])->orderBy('key');
        if ($locked) {
            $states->lockForUpdate();
        }
        $states = $states->get()->keyBy('key');
        if (!isset($states[FbMarketplaceWorkflow::IMPORT_KEY], $states['marketplace-properties'])) {
            throw ValidationException::withMessages(['internalHoldRelease' => 'Cutover/arsip belum lengkap; tidak ada hold dilepas.']);
        }
        $cutover = $states[FbMarketplaceWorkflow::IMPORT_KEY]->payload;
        $mappingHolds = $cutover['legacy_possible_property_holds'] ?? [];
        $pairs = $unique = [];
        foreach ($mappingHolds as $seller => $properties) {
            foreach ($properties as $property => $items) {
                foreach ($items as $item) {
                    $pairs[$seller . ':' . $property . ':' . $item] = true;
                    $unique[$seller . ':' . $item] = true;
                }
            }
        }
        $candidates = $excluded = $bySeller = [];
        $profiles = app(FbMarketplaceWorkflow::class)->profiles();
        $fingerprint = hash_init('sha256');
        $preserved = hash_init('sha256');
        $query = FbMarketplaceListing::orderBy('id');
        if ($locked) {
            $query->lockForUpdate();
        }
        foreach ($query->cursor() as $listing) {
            $release = false;
            if ($listing->protected) {
                $reason = match (true) {
                    $this->preservedItem($listing) => 'permanent_skip_or_accepted_exception',
                    !isset($profiles[$listing->seller_id]) => 'retired_or_unmapped_profile',
                    !$listing->legacy || !$this->internalHold($listing) => 'unknown_protection_preserved',
                    default => null,
                };
                if ($reason === null) {
                    $release = true;
                    $candidates[] = ['id' => $listing->id, 'version' => $listing->version, 'seller_id' => $listing->seller_id, 'item_id' => $listing->item_id, 'property_id' => $listing->property_id];
                    $bySeller[$listing->seller_id] = ($bySeller[$listing->seller_id] ?? 0) + 1;
                } else {
                    $excluded[$reason] = ($excluded[$reason] ?? 0) + 1;
                }
            }
            hash_update($fingerprint, $this->hash($listing->toArray()));
            hash_update($preserved, $this->hash($this->preservedRow($listing->toArray(), $release)));
        }
        $stateHashes = $states->map(fn($s) => hash('sha256', $s->getRawOriginal('payload')))->all();
        hash_update($fingerprint, $this->hash($stateHashes));
        return ['version' => self::KEY, 'already_released' => $this->receipt() !== null, 'candidate_count' => count($candidates), 'by_seller' => $bySeller, 'excluded' => $excluded, 'mapping_hold_items' => count($unique), 'mapping_hold_pairs' => count($pairs), 'mapping_holds_sha256' => $this->hash($mappingHolds), 'state_sha256' => $stateHashes, 'fingerprint' => hash_final($fingerprint), 'preserved_sha256' => hash_final($preserved), 'candidates' => $candidates, 'external_writes' => 0, 'approval_changes' => 0];
    }
    public function release(string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return Cache::lock(self::KEY, 600)->block(5, fn() => DB::transaction(function () use ($fingerprint) {
            if ($receipt = $this->receipt()) {
                return $receipt;
                // One owner decision, never a standing waiver of future holds.
            }
            $plan = $this->plan(locked: true);
            if (!hash_equals($plan['fingerprint'], $fingerprint) || $plan['candidate_count'] === 0 && $plan['mapping_hold_pairs'] === 0) {
                throw ValidationException::withMessages(['internalHoldRelease' => 'Preview berubah/kosong. Muat ulang; tidak ada perubahan parsial.']);
            }
            $ids = array_column($plan['candidates'], 'id');
            foreach ($plan['candidates'] as $candidate) {
                $listing = FbMarketplaceListing::findOrFail($candidate['id']);
                $before = $listing->toArray();
                $listing->protected = false;
                $listing->version++;
                $listing->save();
                DB::table('fb_marketplace_listing_events')->insert(['listing_id' => $listing->id, 'actor_id' => auth()->id(), 'kind' => 'owner_internal_hold_released', 'before' => json_encode($before, JSON_THROW_ON_ERROR), 'after' => json_encode($listing->fresh()->toArray(), JSON_THROW_ON_ERROR), 'created_at' => now()]);
            }
            $after = hash_init('sha256');
            foreach (FbMarketplaceListing::orderBy('id')->cursor() as $listing) {
                hash_update($after, $this->hash($this->preservedRow($listing->toArray(), in_array($listing->id, $ids, true))));
                if (in_array($listing->id, $ids, true) && $listing->protected) {
                    throw ValidationException::withMessages(['internalHoldRelease' => 'Readback hold gagal; seluruh batch dibatalkan.']);
                }
            }
            $after = hash_final($after);
            if (!hash_equals($plan['preserved_sha256'], $after)) {
                throw ValidationException::withMessages(['internalHoldRelease' => 'Field non-target berubah; seluruh batch dibatalkan.']);
            }
            foreach ($plan['state_sha256'] as $key => $hash) {
                if (!hash_equals($hash, hash('sha256', RecurringIssueState::where('key', $key)->firstOrFail()->getRawOriginal('payload')))) {
                    throw ValidationException::withMessages(['internalHoldRelease' => 'Arsip/cutover berubah; seluruh batch dibatalkan.']);
                }
            }
            $receipt = array_diff_key($plan, array_flip(['candidates', 'already_released', 'preserved_sha256']));
            $receipt += ['released_at' => now()->utc()->toIso8601String(), 'actor_id' => auth()->id(), 'listing_ids' => $ids, 'preserved_fields_before_sha256' => $plan['preserved_sha256'], 'preserved_fields_after_sha256' => $after, 'authority' => 'Owner confirmed 17 November 2026: clear internal Facebook mapping/content holds only; retain permanent skips and accepted exceptions. No platform action or verification implied.'];
            RecurringIssueState::create(['key' => self::KEY, 'payload' => $receipt]);
            if ($this->hash($this->receipt() ?? []) !== $this->hash($receipt)) {
                throw ValidationException::withMessages(['internalHoldRelease' => 'Readback receipt gagal; seluruh batch dibatalkan.']);
            }
            return $receipt;
        }));
    }
    public function mappingHoldsWaived(array $currentHolds): bool
    {
        $receipt = $this->receipt();
        return ($receipt['version'] ?? null) === self::KEY && hash_equals($receipt['mapping_holds_sha256'] ?? '', $this->hash($currentHolds));
    }
}
