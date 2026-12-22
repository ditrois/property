<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
/** Exact #2341 decision only; no Facebook writer or raw archive mutation. */
class FbMarketplaceRenon302Continuation
{
    use \App\RuntimeConfig\Generated\C_6836eaf1c21eb205fdd89209;
    private function hash(array $value): string
    {
        return app(FbMarketplaceHistoricalBaselines::class)->hash($value);
    }
    public function receipt(): ?array
    {
        return RecurringIssueState::where('key', self::KEY)->first()?->payload;
    }
    private function context(bool $applying): array
    {
        $property = Property::withTrashed()->find(302);
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->first();
        if (!$property || $property->trashed() || $property->status !== 'Published' || $property->hide_price || !$archive || !RecurringIssueState::where('key', FbMarketplaceWorkflow::IMPORT_KEY)->exists()) {
            $this->fail('Published visible-price302 and imported archive required.');
        }
        $assignments = [];
        foreach ([self::DELETED => ['2026-10-31', 'approved'], self::REJECTED => ['2026-11-01', 'rejected']] as $item => [$date, $status]) {
            $matches = collect($archive->payload['assignments'] ?? [])->filter(fn($a) => is_array($a) && ($a['property_id'] ?? null) === 302 && ($a['account'] ?? null) === \App\Support\RuntimePolicy::text('extension.texts.T_ee0d440fbd4ee292b501c90a') && ($a['date'] ?? null) === $date && ($a['status'] ?? null) === 'published' && ($a['approval_status'] ?? null) === $status && ($a['marketplace_url'] ?? null) === $this->url((string) $item) && empty($a['permanent_skip']) && empty($a['protected']));
            if ($matches->count() !== 1) {
                $this->fail('Exact original B/C assignment missing, changed or ambiguous; preserve capacity.');
            }
            $assignments[$item] = $matches->first();
        }
        $waiver = $assignments[self::REJECTED]['accepted_existing_offer_resolution'] ?? [];
        if (($waiver['disposition'] ?? null) !== 'accepted_existing_offer_by_user' || ($waiver['seller_id'] ?? null) !== self::SELLER || ($waiver['property_id'] ?? null) !== 302 || ($waiver['existing_marketplace_url'] ?? null) !== $this->url(self::DELETED) || FbMarketplaceListing::where('item_id', self::REJECTED)->exists()) {
            $this->fail('Original rejected/waived C must remain archive-only and unchanged; no recovery or approval.');
        }
        $deleted = FbMarketplaceListing::where('item_id', self::DELETED)->first();
        if (!$deleted || $deleted->property_id !== 302 || $deleted->seller_id !== self::SELLER || $deleted->url !== $this->url(self::DELETED) || $deleted->protected || $deleted->status !== ($applying ? 'unknown' : 'deleted')) {
            $this->fail('Exact unprotected Pakyan B must be unknown before apply, owner-reported deleted afterward.');
        }
        $anchor = FbMarketplaceListing::where('item_id', self::ANCHOR)->first();
        $snapshot = app(FbMarketplaceWorkflow::class)->snapshot($property);
        if (!$anchor || $anchor->property_id !== 302 || $anchor->seller_id !== self::SELLER || $anchor->url !== $this->url(self::ANCHOR) || $anchor->protected || $anchor->status !== 'active' || !$anchor->approval_verified || !$anchor->baseline_verified || $anchor->buyer_seller_id !== \App\Support\RuntimePolicy::text('extension.texts.T_a585346414eebd5e11452848') || !$anchor->owner_verified_at || !$anchor->buyer_verified_at || $anchor->owner_verified_at->isFuture() || $anchor->buyer_verified_at->isFuture() || $anchor->owner_verified_at->lt(now()->subDay()) || $anchor->buyer_verified_at->lt(now()->subDay()) || $this->hash($anchor->source_snapshot ?? []) !== $this->hash($snapshot)) {
            $this->fail('Fresh genuine owner/buyer verified A and current source baseline required.');
        }
        return ['source_hash' => $this->hash($snapshot), 'archive_hash' => $this->hash($archive->payload), 'assignments_hash' => $this->hash($assignments), 'anchor_hash' => $this->hash($anchor->toArray()), 'native_hash' => $this->hash(FbMarketplaceListing::where('property_id', 302)->orderBy('id')->get()->map->toArray()->all())];
    }
    public function preview(): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        $preview = ['policy' => self::KEY, 'property_id' => 302, 'seller_id' => self::SELLER, 'deleted_item' => self::DELETED, 'preserved_rejection' => self::REJECTED, 'anchor' => self::ANCHOR, 'historical_ceiling' => 4, 'extra_historical_slots' => 1, 'active_target' => 3, 'authority' => self::AUTHORITY, ...$this->context(applying: true), 'native_changes' => 1, 'new_native_rows' => 0, 'archive_changes' => 0, 'approval_promotions' => 0, 'external_writes' => 0, 'facebook_deletion_verified' => false];
        $preview['fingerprint'] = $this->hash($preview);
        return $preview;
    }
    public function apply(string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return DB::transaction(function () use ($fingerprint) {
            Property::withTrashed()->lockForUpdate()->findOrFail(302);
            RecurringIssueState::whereIn('key', ['marketplace-properties', FbMarketplaceWorkflow::IMPORT_KEY, self::KEY])->orderBy('id')->lockForUpdate()->get();
            FbMarketplaceListing::where('property_id', 302)->orderBy('id')->lockForUpdate()->get();
            if ($receipt = $this->receipt()) {
                if (!hash_equals($receipt['fingerprint'] ?? '', $fingerprint)) {
                    $this->fail('Immutable exact302 receipt; no reset or retarget.');
                }
                return $receipt;
            }
            $preview = $this->preview();
            if (!hash_equals($preview['fingerprint'], $fingerprint)) {
                $this->fail('Preview changed; reload. No partial writes.');
            }
            $row = FbMarketplaceListing::where('item_id', self::DELETED)->firstOrFail();
            $before = $row->toArray();
            $row->update(['status' => 'deleted', 'approval_verified' => false, 'observed_at' => now(), 'version' => $row->version + 1, 'evidence' => self::AUTHORITY]);
            $changed = array_flip(['status', 'approval_verified', 'observed_at', 'version', 'evidence', 'updated_at']);
            if ($row->fresh()->status !== 'deleted' || $this->hash(array_diff_key($before, $changed)) !== $this->hash(array_diff_key($row->fresh()->toArray(), $changed))) {
                $this->fail('Saved deletion/non-target readback mismatch; rollback.');
            }
            DB::table('fb_marketplace_listing_events')->insert(['listing_id' => $row->id, 'actor_id' => auth()->id(), 'kind' => 'owner_reported_deleted_replacement_authorized', 'before' => json_encode($before, JSON_THROW_ON_ERROR), 'after' => json_encode($row->fresh()->toArray(), JSON_THROW_ON_ERROR), 'created_at' => now()]);
            $receipt = [...$preview, 'actor_id' => auth()->id(), 'applied_at' => now()->toIso8601String()];
            RecurringIssueState::create(['key' => self::KEY, 'payload' => $receipt]);
            if ($this->hash($receipt) !== $this->hash($this->receipt() ?? [])) {
                $this->fail('Receipt readback failed; rollback.');
            }
            return $receipt;
        });
    }
    public function policy(int $property): ?array
    {
        if ($property !== 302 || !$receipt = $this->receipt()) {
            return null;
        }
        $unsigned = $receipt;
        unset($unsigned['fingerprint'], $unsigned['actor_id'], $unsigned['applied_at']);
        $valid = ($receipt['policy'] ?? null) === self::KEY && ($receipt['property_id'] ?? null) === 302 && ($receipt['seller_id'] ?? null) === self::SELLER && ($receipt['deleted_item'] ?? null) === self::DELETED && ($receipt['preserved_rejection'] ?? null) === self::REJECTED && ($receipt['anchor'] ?? null) === self::ANCHOR && ($receipt['historical_ceiling'] ?? null) === 4 && ($receipt['extra_historical_slots'] ?? null) === 1 && ($receipt['active_target'] ?? null) === 3 && ($receipt['authority'] ?? null) === self::AUTHORITY && hash_equals($this->hash($unsigned), $receipt['fingerprint'] ?? '');
        try {
            $current = $this->context(applying: false);
            foreach (['source_hash', 'archive_hash', 'assignments_hash'] as $field) {
                $valid = $valid && hash_equals($receipt[$field] ?? '', $current[$field]);
            }
        } catch (ValidationException) {
            $valid = false;
        }
        return [...$receipt, 'valid' => $valid];
    }
    public function releasedItems(): array
    {
        return $this->policy(302)['valid'] ?? false ? [['property_id' => 302, 'seller_id' => self::SELLER, 'item_id' => self::DELETED, 'listing_id' => FbMarketplaceListing::where('item_id', self::DELETED)->value('id')]] : [];
    }
    public function permitsPreservedRejection(string $seller, int $property, string $item, string $status): bool
    {
        return $property === 302 && $seller === self::SELLER && $item === self::REJECTED && $status === 'rejected' && ($this->policy(302)['valid'] ?? false);
    }
    private function url(string $id): string
    {
        return 'https://www.facebook.com/marketplace/item/' . $id . '/';
    }
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['renon302' => $message]);
    }
}
