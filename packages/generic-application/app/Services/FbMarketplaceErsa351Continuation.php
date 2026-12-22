<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
/** #2311 only: retain one counted old rejection and permit one extra historical slot. */
class FbMarketplaceErsa351Continuation
{
    use \App\RuntimeConfig\Generated\C_b2c6d948dc2810f6cca0790e;
    private function hash(array $data): string
    {
        return app(FbMarketplaceHistoricalBaselines::class)->hash($data);
    }
    public function receipt(): ?array
    {
        return RecurringIssueState::where('key', self::KEY)->first()?->payload;
    }
    private function context(): array
    {
        $property = Property::withTrashed()->find(351);
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->first();
        $cutover = RecurringIssueState::where('key', FbMarketplaceWorkflow::IMPORT_KEY)->first();
        $old = collect($archive?->payload['marketplace_sheet_reconciliation']['records'] ?? [])->filter(fn($a) => ($a['seller_id'] ?? null) === self::SELLER && ($a['item_id'] ?? null) === self::REJECTED && ($a['marketplace_url'] ?? null) === 'https://www.facebook.com/marketplace/item/' . self::REJECTED . '/' && ($a['code'] ?? null) === 'RA2' && ($a['status'] ?? null) === 'rejected' && ($a['status_raw'] ?? null) === 'Deleted — approved rejected-offer cleanup; owner/buyer verified' && ($a['property_id'] ?? null) === null && !($a['permanent_skip'] ?? false) && !($a['accepted_exception'] ?? false) && ($a['source_url'] ?? null) === \App\Support\RuntimePolicy::text('extension.texts.T_913cbef868cd008952e26687'));
        $anchor = FbMarketplaceListing::where('item_id', self::ANCHOR)->first();
        if (!$property || $property->trashed() || $property->status !== 'Published' || $property->hide_price || !RecurringIssueState::where('key', FbMarketplaceWorkflow::IMPORT_KEY)->exists() || $old->count() !== 1 || !in_array(self::REJECTED, $cutover?->payload['legacy_unmapped_items'][self::SELLER] ?? [], true) || FbMarketplaceListing::where('item_id', self::REJECTED)->exists() || !$anchor || $anchor->seller_id !== self::SELLER || $anchor->property_id !== 351 || $anchor->url !== 'https://www.facebook.com/marketplace/item/' . self::ANCHOR . '/' || $anchor->protected || $anchor->status !== 'active' || !$anchor->approval_verified || !$anchor->baseline_verified || $anchor->buyer_seller_id !== \App\Support\RuntimePolicy::text('extension.texts.T_a585346414eebd5e11452848') || !$anchor->owner_verified_at || !$anchor->buyer_verified_at || $anchor->owner_verified_at->isFuture() || $anchor->buyer_verified_at->isFuture() || $anchor->owner_verified_at->lt(now()->subDay()) || $anchor->buyer_verified_at->lt(now()->subDay())) {
            $this->fail(\App\Support\RuntimePolicy::text('extension.texts.T_b9878c67c3b8bbd07593bfd7'));
        }
        $second = FbMarketplaceListing::where('item_id', self::SECOND_ANCHOR)->first();
        if (!$second || $second->seller_id !== self::SELLER || $second->property_id !== 351 || $second->url !== 'https://www.facebook.com/marketplace/item/' . self::SECOND_ANCHOR . '/' || $second->protected || $second->status !== 'active' || !$second->approval_verified || !$second->baseline_verified || $second->buyer_seller_id !== \App\Support\RuntimePolicy::text('extension.texts.T_a585346414eebd5e11452848') || !$second->owner_verified_at || !$second->buyer_verified_at || $second->owner_verified_at->isFuture() || $second->buyer_verified_at->isFuture() || $second->owner_verified_at->lt(now()->subDay()) || $second->buyer_verified_at->lt(now()->subDay())) {
            $this->fail('Need the second exact fresh verified Ersa351 anchor; never manufacture a free slot.');
        }
        $snapshot = app(FbMarketplaceWorkflow::class)->snapshot($property);
        if ($this->hash($anchor->source_snapshot ?? []) !== $this->hash($snapshot) || $this->hash($second->source_snapshot ?? []) !== $this->hash($snapshot)) {
            $this->fail(\App\Support\RuntimePolicy::text('extension.texts.T_7375e85c530af91da86ee9ae'));
        }
        return ['source_hash' => $this->hash($snapshot), 'old_rejection_hash' => $this->hash($old->first()), 'anchor_hash' => $this->hash($anchor->toArray()), 'second_anchor_hash' => $this->hash($second->toArray()), 'archive_hash' => $this->hash($archive->payload), 'cutover_hash' => $this->hash($cutover->payload), 'native_hash' => $this->hash(FbMarketplaceListing::where('property_id', 351)->orderBy('id')->get()->map->toArray()->all())];
    }
    public function preview(): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        $preview = ['policy' => self::KEY, 'property_id' => 351, 'seller_id' => self::SELLER, 'preserved_rejection' => self::REJECTED, 'anchor' => self::ANCHOR, 'second_anchor' => self::SECOND_ANCHOR, 'historical_ceiling' => 4, 'extra_historical_slots' => 1, 'active_target' => 3, 'authority' => self::AUTHORITY, ...$this->context(), 'native_changes' => 0, 'archive_changes' => 0, 'approval_changes' => 0, 'external_writes' => 0];
        $preview['fingerprint'] = $this->hash($preview);
        return $preview;
    }
    public function apply(string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return DB::transaction(function () use ($fingerprint) {
            Property::withTrashed()->lockForUpdate()->findOrFail(351);
            RecurringIssueState::whereIn('key', ['marketplace-properties', FbMarketplaceWorkflow::IMPORT_KEY, self::KEY])->orderBy('id')->lockForUpdate()->get();
            FbMarketplaceListing::where('property_id', 351)->orderBy('id')->lockForUpdate()->get();
            if ($receipt = $this->receipt()) {
                if (!hash_equals($receipt['fingerprint'] ?? '', $fingerprint)) {
                    $this->fail('Immutable receipt; never reset or retarget.');
                }
                return $receipt;
            }
            $preview = $this->preview();
            if (!hash_equals($preview['fingerprint'], $fingerprint)) {
                $this->fail('Preview changed; reload before confirming.');
            }
            $receipt = [...$preview, 'actor_id' => auth()->id(), 'applied_at' => now()->toIso8601String()];
            RecurringIssueState::create(['key' => self::KEY, 'payload' => $receipt]);
            if (!hash_equals($this->hash($receipt), $this->hash($this->receipt() ?? []))) {
                $this->fail('Receipt readback failed; rollback.');
            }
            return $receipt;
        });
    }
    public function policy(int $property): ?array
    {
        if ($property !== 351 || !$receipt = $this->receipt()) {
            return null;
        }
        $unsigned = $receipt;
        unset($unsigned['fingerprint'], $unsigned['actor_id'], $unsigned['applied_at']);
        $valid = ($receipt['policy'] ?? null) === self::KEY && ($receipt['property_id'] ?? null) === 351 && ($receipt['seller_id'] ?? null) === self::SELLER && ($receipt['preserved_rejection'] ?? null) === self::REJECTED && ($receipt['anchor'] ?? null) === self::ANCHOR && ($receipt['second_anchor'] ?? null) === self::SECOND_ANCHOR && ($receipt['historical_ceiling'] ?? null) === 4 && ($receipt['extra_historical_slots'] ?? null) === 1 && ($receipt['active_target'] ?? null) === 3 && ($receipt['authority'] ?? null) === self::AUTHORITY && hash_equals($this->hash($unsigned), $receipt['fingerprint'] ?? '');
        try {
            $current = $this->context();
            foreach (['source_hash', 'old_rejection_hash', 'cutover_hash'] as $field) {
                $valid = $valid && hash_equals($receipt[$field] ?? '', $current[$field]);
            }
        } catch (ValidationException) {
            $valid = false;
        }
        return [...$receipt, 'valid' => $valid];
    }
    public function permitsPreservedRejection(string $seller, int $property, string $item, string $status): bool
    {
        return $seller === self::SELLER && $property === 351 && $item === self::REJECTED && $status === 'rejected' && ($this->policy(351)['valid'] ?? false);
    }
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['tegal351' => $message]);
    }
}
