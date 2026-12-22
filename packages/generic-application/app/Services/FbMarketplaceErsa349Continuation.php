<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
/** #2313 only: preserve the waived rejection, count it, and allow two safe new offers. */
class FbMarketplaceErsa349Continuation
{
    use \App\RuntimeConfig\Generated\C_2e77d1d548f59b9c6263847e;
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
        $property = Property::withTrashed()->find(349);
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->first();
        $old = collect($archive?->payload['assignments'] ?? [])->filter(fn($a) => ($a['property_id'] ?? null) === 349 && ($a['account'] ?? null) === \App\Support\RuntimePolicy::text('extension.texts.T_d02b9e74d95507862e084234') && ($a['assigned_at'] ?? null) === '2026-10-18T09:06:22.864Z' && ($a['marketplace_url'] ?? null) === 'https://www.facebook.com/marketplace/item/' . self::REJECTED . '/');
        $anchor = FbMarketplaceListing::where('item_id', self::ANCHOR)->first();
        if (!$property || $property->trashed() || $property->status !== 'Published' || $property->hide_price || !RecurringIssueState::where('key', FbMarketplaceWorkflow::IMPORT_KEY)->exists() || $old->count() !== 1 || ($old->first()['approval_status'] ?? null) !== 'rejected' || !str_contains($old->first()['approval_note'] ?? '', 'user explicitly waived/skipped this #1892 assignment') || !str_contains($old->first()['approval_note'] ?? '', \App\Support\RuntimePolicy::text('extension.texts.T_e1f40b03701a810adf7ea88a')) || FbMarketplaceListing::where('item_id', self::REJECTED)->exists() || !$anchor || $anchor->seller_id !== self::SELLER || $anchor->property_id !== 349 || $anchor->url !== 'https://www.facebook.com/marketplace/item/' . self::ANCHOR . '/' || $anchor->protected || $anchor->status !== 'active' || !$anchor->approval_verified || !$anchor->baseline_verified || $anchor->buyer_seller_id !== \App\Support\RuntimePolicy::text('extension.texts.T_a585346414eebd5e11452848') || !$anchor->owner_verified_at || !$anchor->buyer_verified_at || $anchor->owner_verified_at->isFuture() || $anchor->buyer_verified_at->isFuture() || $anchor->owner_verified_at->lt(now()->subDay()) || $anchor->buyer_verified_at->lt(now()->subDay())) {
            $this->fail(\App\Support\RuntimePolicy::text('extension.texts.T_0af64da5665a23167277ac71'));
        }
        $snapshot = app(FbMarketplaceWorkflow::class)->snapshot($property);
        if ($this->hash($anchor->source_snapshot ?? []) !== $this->hash($snapshot)) {
            $this->fail('Existing Ersa349 anchor must match the current source baseline.');
        }
        return ['source_hash' => $this->hash($snapshot), 'old_rejection_hash' => $this->hash($old->first()), 'anchor_hash' => $this->hash($anchor->toArray()), 'archive_hash' => $this->hash($archive->payload), 'native_hash' => $this->hash(FbMarketplaceListing::where('property_id', 349)->orderBy('id')->get()->map->toArray()->all())];
    }
    public function preview(): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        $preview = ['policy' => self::KEY, 'property_id' => 349, 'seller_id' => self::SELLER, 'preserved_rejection' => self::REJECTED, 'anchor' => self::ANCHOR, 'historical_ceiling' => 4, 'extra_historical_slots' => 1, 'active_target' => 3, 'authority' => self::AUTHORITY, ...$this->context(), 'native_changes' => 0, 'archive_changes' => 0, 'approval_changes' => 0, 'external_writes' => 0];
        $preview['fingerprint'] = $this->hash($preview);
        return $preview;
    }
    public function apply(string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return DB::transaction(function () use ($fingerprint) {
            Property::withTrashed()->lockForUpdate()->findOrFail(349);
            RecurringIssueState::whereIn('key', ['marketplace-properties', FbMarketplaceWorkflow::IMPORT_KEY, self::KEY])->orderBy('id')->lockForUpdate()->get();
            FbMarketplaceListing::where('property_id', 349)->orderBy('id')->lockForUpdate()->get();
            if ($receipt = $this->receipt()) {
                if (!hash_equals($receipt['fingerprint'] ?? '', $fingerprint)) {
                    $this->fail('Immutable exact receipt; never reset or retarget.');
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
        if ($property !== 349 || !$receipt = $this->receipt()) {
            return null;
        }
        $unsigned = $receipt;
        unset($unsigned['fingerprint'], $unsigned['actor_id'], $unsigned['applied_at']);
        $valid = ($receipt['policy'] ?? null) === self::KEY && ($receipt['property_id'] ?? null) === 349 && ($receipt['seller_id'] ?? null) === self::SELLER && ($receipt['preserved_rejection'] ?? null) === self::REJECTED && ($receipt['anchor'] ?? null) === self::ANCHOR && ($receipt['historical_ceiling'] ?? null) === 4 && ($receipt['extra_historical_slots'] ?? null) === 1 && ($receipt['active_target'] ?? null) === 3 && ($receipt['authority'] ?? null) === self::AUTHORITY && hash_equals($this->hash($unsigned), $receipt['fingerprint'] ?? '');
        try {
            $current = $this->context();
            foreach (['source_hash', 'old_rejection_hash'] as $field) {
                $valid = $valid && hash_equals($receipt[$field] ?? '', $current[$field]);
            }
        } catch (ValidationException) {
            $valid = false;
        }
        return [...$receipt, 'valid' => $valid];
    }
    public function permitsPreservedRejection(string $seller, int $property, string $item, string $status): bool
    {
        return $seller === self::SELLER && $property === 349 && $item === self::REJECTED && $status === 'rejected' && ($this->policy(349)['valid'] ?? false);
    }
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['abianbase349' => $message]);
    }
}
