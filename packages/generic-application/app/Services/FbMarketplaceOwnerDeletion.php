<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
/** Exact owner-reported disposition. Never calls Facebook or rewrites its archive. */
class FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_01b3d43050a18b713fadbe29;
    public const GUIDANCE = 'Pengecualian keputusan owner 24 November 2026: hanya exact URL Pakyan pada receipt owner-reported deletion tidak memakai kapasitas posting baru. Histori tetap tersimpan; bukan bukti penghapusan Facebook. Hitung existing aktif menuju target 3; jangan upload jika sudah 3. Rejected/unknown, review belum terkonfirmasi, reservasi, skips dan batas Facebook tetap berlaku. Pending terkonfirmasi mengikuti fb-submit-verified-slots-v1: tetap memakai slot, bukan approved atau izin repost. Tidak ada posting otomatis.';
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_7d67c6affb862807047dc89f'))), true, flags: JSON_THROW_ON_ERROR);
    }
    public function receipt(): ?array
    {
        return RecurringIssueState::where('key', static::KEY)->first()?->payload;
    }
    private function hash(array $value): string
    {
        return app(FbMarketplaceHistoricalBaselines::class)->hash($value);
    }
    /** Release is valid only for this immutable manifest AND a persisted application receipt. */
    public function releasedItems(): array
    {
        $receipt = $this->receipt();
        if (($receipt['version'] ?? null) !== static::KEY || !hash_equals($receipt['manifest_sha256'] ?? '', $this->hash($this->manifest()))) {
            return [];
        }
        return $receipt['items'] ?? [];
    }
    public function preview(): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return $this->plan();
    }
    private function plan(bool $locked = false): array
    {
        $manifest = $this->manifest();
        $seller = $manifest['seller_id'];
        $states = RecurringIssueState::whereIn('key', ['marketplace-properties', FbMarketplaceWorkflow::IMPORT_KEY])->orderBy('key');
        if ($locked) {
            $states->lockForUpdate();
        }
        $states = $states->get()->keyBy('key');
        if ($states->count() !== 2) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Cutover/arsip belum lengkap; tidak ada status diubah.']);
        }
        $query = FbMarketplaceListing::whereIn('item_id', array_column($manifest['items'], 'item_id'))->orderBy('id');
        if ($locked) {
            $query->lockForUpdate();
        }
        $listings = $query->get()->keyBy('item_id');
        $propertyQuery = Property::withTrashed()->whereIn('id', array_column($manifest['items'], 'property_id'))->orderBy('id');
        if ($locked) {
            $propertyQuery->lockForUpdate();
        }
        $properties = $propertyQuery->get()->keyBy('id');
        $items = $excluded = [];
        foreach ($manifest['items'] as $item) {
            $listing = $listings->get($item['item_id']);
            $property = $properties->get($item['property_id']);
            if ($listing && ($listing->seller_id !== $seller || $listing->property_id !== $item['property_id'])) {
                throw ValidationException::withMessages(['ownerDeletion' => 'Konflik exact seller/item/property; seluruh batch dibatalkan.']);
            }
            if (!$listing) {
                $archived = ($item['archive_only'] ?? false) && collect($states['marketplace-properties']->payload['assignments'] ?? [])->contains(fn($row) => ($row['property_id'] ?? null) === $item['property_id'] && ($row['account'] ?? null) === \App\Support\RuntimePolicy::text('extension.texts.T_ee0d440fbd4ee292b501c90a') && preg_match('~/marketplace/item/' . preg_quote($item['item_id'], '~') . '/?(?:[?#].*)?$~', $row['marketplace_url'] ?? '') === 1);
                if (!$archived) {
                    throw ValidationException::withMessages(['ownerDeletion' => 'Exact record/arsip tidak ditemukan; jangan mengarang mapping.']);
                }
            }
            $reason = match (true) {
                !$property || $property->trashed() || $property->status !== 'Published' => 'source_not_published',
                (bool) $listing?->protected => 'protected_skip_or_exception',
                $listing && !in_array($listing->status, ['active', 'unknown', 'deleted'], true) => 'changed_status_preserved',
                default => null,
            };
            if ($reason) {
                $excluded[] = [...$item, 'reason' => $reason];
            } else {
                $items[] = [...$item, 'seller_id' => $seller, 'listing_id' => $listing?->id, 'version' => $listing?->version];
            }
        }
        $stateHashes = $states->map(fn($s) => hash('sha256', $s->getRawOriginal('payload')))->all();
        $fingerprint = $this->hash(['manifest' => $manifest, 'listings' => $listings->map->toArray()->all(), 'sources' => $properties->map(fn($p) => [$p->id, $p->status, $p->deleted_at])->all(), 'states' => $stateHashes]);
        return ['version' => static::KEY, 'manifest_sha256' => $this->hash($manifest), 'fingerprint' => $fingerprint, 'items' => $items, 'excluded' => $excluded, 'state_sha256' => $stateHashes, 'native_count' => count(array_filter($items, fn($i) => $i['listing_id'] !== null)), 'archive_reference_count' => count(array_filter($items, fn($i) => $i['listing_id'] === null)), 'property_count' => count(array_unique(array_column($items, 'property_id'))), 'external_writes' => 0, 'facebook_deletion_verified' => false];
    }
    public function apply(string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return Cache::lock(static::KEY, 120)->block(5, fn() => DB::transaction(function () use ($fingerprint) {
            if ($receipt = $this->receipt()) {
                return $receipt;
                // Idempotent owner decision, not a standing reset for future listings.
            }
            $plan = $this->plan(locked: true);
            if (!hash_equals($plan['fingerprint'], $fingerprint) || empty($plan['items'])) {
                throw ValidationException::withMessages(['ownerDeletion' => 'Preview berubah/kosong; muat ulang. Tidak ada perubahan parsial.']);
            }
            $at = now();
            foreach ($plan['items'] as $item) {
                if ($item['listing_id'] === null) {
                    continue;
                    // Preserve an uncertain alias as a separate archival reference, not a fabricated native offer.
                }
                $listing = FbMarketplaceListing::findOrFail($item['listing_id']);
                $before = $listing->toArray();
                $listing->update(['status' => 'deleted', 'approval_verified' => false, 'observed_at' => $at, 'version' => $listing->version + 1, 'evidence' => $this->deletionEvidence()]);
                $saved = $listing->fresh();
                $changed = ['status', 'approval_verified', 'observed_at', 'version', 'evidence', 'updated_at'];
                if ($saved->status !== 'deleted' || $this->hash(array_diff_key($before, array_flip($changed))) !== $this->hash(array_diff_key($saved->toArray(), array_flip($changed)))) {
                    throw ValidationException::withMessages(['ownerDeletion' => 'Readback/field non-target tidak cocok; seluruh batch dibatalkan.']);
                }
                DB::table('fb_marketplace_listing_events')->insert(['listing_id' => $listing->id, 'actor_id' => auth()->id(), 'kind' => 'owner_reported_deleted_replacement_authorized', 'before' => json_encode($before, JSON_THROW_ON_ERROR), 'after' => json_encode($saved->toArray(), JSON_THROW_ON_ERROR), 'created_at' => $at]);
            }
            foreach ($plan['state_sha256'] as $key => $hash) {
                if (!hash_equals($hash, hash('sha256', RecurringIssueState::where('key', $key)->firstOrFail()->getRawOriginal('payload')))) {
                    throw ValidationException::withMessages(['ownerDeletion' => 'Arsip/cutover berubah; seluruh batch dibatalkan.']);
                }
            }
            $receipt = [...$plan, 'applied_at' => $at->utc()->toIso8601String(), 'actor_id' => auth()->id(), 'authority' => $this->manifest()['authority'], 'basis' => 'owner_reported_not_platform_verified'];
            RecurringIssueState::create(['key' => static::KEY, 'payload' => $receipt]);
            if ($this->hash($this->receipt() ?? []) !== $this->hash($receipt)) {
                throw ValidationException::withMessages(['ownerDeletion' => 'Receipt readback gagal; seluruh batch dibatalkan.']);
            }
            return $receipt;
        }));
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . static::KEY . '. Owner decision dated 24 November 2026: treat this exact unavailable Pakyan offer as deleted for planning; allow new slots only until 3 approved active per property. Not Facebook-verified deletion, not a deletion action/date or approval. Earlier observations, source baseline and all history retained.';
    }
}
