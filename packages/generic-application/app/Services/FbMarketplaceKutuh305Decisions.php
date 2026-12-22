<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
/** Exact #2340 decisions. No generic deletion, alias merger or reservation waiver. */
class FbMarketplaceKutuh305Decisions
{
    use \App\RuntimeConfig\Generated\C_2c0d25aaf68814ba2584e5e5;
    public function receipt(): ?array
    {
        return RecurringIssueState::where('key', self::KEY)->first()?->payload;
    }
    private function hash(array $value): string
    {
        return app(FbMarketplaceHistoricalBaselines::class)->hash($value);
    }
    private function context(bool $fresh): array
    {
        $property = Property::withTrashed()->find(305);
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->first();
        if (!$property || $property->trashed() || $property->status !== 'Published' || $property->hide_price || !$archive || !RecurringIssueState::where('key', FbMarketplaceWorkflow::IMPORT_KEY)->exists()) {
            $this->fail('Published visible-price source and complete imported archive required.');
        }
        $rows = [];
        foreach ([...self::DELETED, self::REFERENCE, self::RECOVERED, \App\Support\RuntimePolicy::text('extension.texts.T_b2f06e55e1353d7713bf7769'), \App\Support\RuntimePolicy::text('extension.texts.T_1f754384febc86cf687711a0')] as $item) {
            $row = FbMarketplaceListing::where('item_id', $item)->first();
            $seller = in_array($item, [\App\Support\RuntimePolicy::text('extension.texts.T_b2f06e55e1353d7713bf7769'), \App\Support\RuntimePolicy::text('extension.texts.T_1f754384febc86cf687711a0')], true) ? self::NI : self::PAKYAN;
            if (!$row || $row->property_id !== 305 || $row->seller_id !== $seller || $row->protected || $row->url !== 'https://www.facebook.com/marketplace/item/' . $item . '/') {
                $this->fail('Exact property/seller/item missing, conflicted or protected.');
            }
            if (in_array($item, self::DELETED, true)) {
                if (!in_array($row->status, $fresh ? ['unknown', 'deleted'] : ['deleted'], true)) {
                    $this->fail('Owner-deleted offer changed state; preserve it and recheck.');
                }
            } elseif ($item === self::REFERENCE) {
                // This old review event is retained, NOT rewritten to unknown to fit a generic link.
                if ($row->status !== 'under_review' || $row->submitted_at || $row->approval_verified) {
                    $this->fail('Original group-only history changed; no automatic relinking.');
                }
            } elseif ($row->status !== 'active' || !$row->approval_verified || !$row->owner_verified_at || !$row->buyer_verified_at || $row->buyer_seller_id !== \App\Support\RuntimePolicy::text('extension.texts.T_3401577f4ecddbc948cc4286')) {
                $this->fail(\App\Support\RuntimePolicy::text('extension.texts.T_93bf8505268fd19494f8efee'));
            } elseif ($fresh && ($row->owner_verified_at->isFuture() || $row->buyer_verified_at->isFuture() || $row->owner_verified_at->lt(now()->subDay()) || $row->buyer_verified_at->lt(now()->subDay()))) {
                $this->fail('Fresh owner and independent buyer observations required.');
            }
            $rows[$item] = $row;
        }
        if (DB::table('fb_marketplace_reference_links')->whereIn('reference_id', [$rows[self::REFERENCE]->id, $rows[self::RECOVERED]->id])->orWhereIn('marketplace_id', [$rows[self::REFERENCE]->id, $rows[self::RECOVERED]->id])->exists()) {
            $this->fail('Existing reference link conflicts; never create a second chain.');
        }
        $reservations = collect($archive->payload['assignments'] ?? [])->filter(fn($a) => is_array($a) && ($a['property_id'] ?? null) === 305 && ($a['account'] ?? null) === \App\Support\RuntimePolicy::text('extension.texts.T_ee0d440fbd4ee292b501c90a') && ($a['date'] ?? null) === '2026-08-21' && ($a['status'] ?? null) === 'published' && ($a['approval_status'] ?? null) === 'rejected' && blank($a['marketplace_url'] ?? null) && blank($a['url'] ?? null) && ($a['published_at'] ?? null) === '2026-08-21T04:58:16Z');
        if ($reservations->count() !== 1) {
            $this->fail('Exact waived21August reservation missing/changed/ambiguous; preserve all others.');
        }
        $reservationHash = $this->hash($reservations->first());
        return compact('property', 'archive', 'rows', 'reservationHash');
    }
    public function preview(array $proof): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        if (($proof['group_url'] ?? null) !== self::GROUP || !($proof['same_group_destination_verified'] ?? false)) {
            $this->fail('Verify exact unchanged group permalink in both original and recovered owner panels.');
        }
        $data = $this->context(true);
        $preview = ['policy' => self::KEY, 'property_id' => 305, 'authority' => self::AUTHORITY, 'owner_deleted_items' => self::DELETED, 'owner_deleted_seller' => self::PAKYAN, 'reference_item' => self::REFERENCE, 'marketplace_item' => self::RECOVERED, 'group_url' => self::GROUP, 'ni_seller' => self::NI, 'historical_ceiling' => 4, 'extra_historical_slots' => 1, 'active_target' => 3, 'archive_reservation_changes' => 0, 'waived_reservation_count' => 1, 'waived_reservation_hash' => $data['reservationHash'], 'source_hash' => $this->hash(app(FbMarketplaceWorkflow::class)->snapshot($data['property'])), 'archive_hash' => $this->hash($data['archive']->payload), 'native_hash' => $this->hash(FbMarketplaceListing::where('property_id', 305)->orderBy('id')->get()->map->toArray()->all()), 'anchor_ids' => array_map(fn($r) => $r->id, $data['rows']), 'external_writes' => 0, 'archive_changes' => 0, 'facebook_deletion_verified' => false];
        $preview['fingerprint'] = $this->hash($preview);
        return $preview;
    }
    public function apply(array $proof, string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return DB::transaction(function () use ($proof, $fingerprint) {
            Property::withTrashed()->lockForUpdate()->findOrFail(305);
            RecurringIssueState::whereIn('key', ['marketplace-properties', FbMarketplaceWorkflow::IMPORT_KEY, self::KEY])->orderBy('id')->lockForUpdate()->get();
            FbMarketplaceListing::where('property_id', 305)->orderBy('id')->lockForUpdate()->get();
            if ($existing = $this->receipt()) {
                if (!hash_equals($existing['fingerprint'] ?? '', $fingerprint)) {
                    $this->fail('Immutable decision receipt; no new slot reset.');
                }
                return $existing;
            }
            $preview = $this->preview($proof);
            if (!hash_equals($preview['fingerprint'], $fingerprint)) {
                $this->fail('Preview changed; no partial write.');
            }
            foreach (self::DELETED as $item) {
                $row = FbMarketplaceListing::where('item_id', $item)->firstOrFail();
                $before = $row->toArray();
                $row->update(['status' => 'deleted', 'approval_verified' => false, 'version' => $row->version + 1, 'observed_at' => now(), 'evidence' => 'OWNER-REPORTED DELETED / ' . self::KEY . '. ' . self::AUTHORITY . ' Not an agent deletion or Facebook-verified deletion. Earlier evidence retained in append-only event.']);
                $after = $row->fresh()->toArray();
                $changed = ['status', 'approval_verified', 'version', 'observed_at', 'evidence', 'updated_at'];
                if ($this->hash(array_diff_key($before, array_flip($changed))) !== $this->hash(array_diff_key($after, array_flip($changed)))) {
                    $this->fail('Non-target preservation failed; rollback.');
                }
                DB::table('fb_marketplace_listing_events')->insert(['listing_id' => $row->id, 'actor_id' => auth()->id(), 'kind' => 'owner_reported_deleted_replacement_authorized', 'before' => json_encode($before, JSON_THROW_ON_ERROR), 'after' => json_encode($after, JSON_THROW_ON_ERROR), 'created_at' => now()]);
            }
            $receipt = [...$preview, 'applied_at' => now()->toIso8601String(), 'actor_id' => auth()->id()];
            RecurringIssueState::create(['key' => self::KEY, 'payload' => $receipt]);
            if ($this->hash($this->receipt() ?? []) !== $this->hash($receipt)) {
                $this->fail('Persisted receipt readback failed; rollback.');
            }
            return $receipt;
        });
    }
    public function policy(int $property): ?array
    {
        if ($property !== 305 || !$receipt = $this->receipt()) {
            return null;
        }
        $unsigned = $receipt;
        unset($unsigned['fingerprint'], $unsigned['applied_at'], $unsigned['actor_id']);
        $valid = ($receipt['policy'] ?? null) === self::KEY && ($receipt['property_id'] ?? null) === 305 && ($receipt['authority'] ?? null) === self::AUTHORITY && ($receipt['owner_deleted_items'] ?? null) === self::DELETED && ($receipt['owner_deleted_seller'] ?? null) === self::PAKYAN && ($receipt['reference_item'] ?? null) === self::REFERENCE && ($receipt['marketplace_item'] ?? null) === self::RECOVERED && ($receipt['group_url'] ?? null) === self::GROUP && ($receipt['ni_seller'] ?? null) === self::NI && ($receipt['historical_ceiling'] ?? null) === 4 && ($receipt['extra_historical_slots'] ?? null) === 1 && ($receipt['active_target'] ?? null) === 3 && ($receipt['archive_reservation_changes'] ?? null) === 0 && ($receipt['waived_reservation_count'] ?? null) === 1 && hash_equals($this->hash($unsigned), $receipt['fingerprint'] ?? '');
        try {
            $data = $this->context(false);
            $valid = $valid && $this->hash($receipt['anchor_ids'] ?? []) === $this->hash(array_map(fn($r) => $r->id, $data['rows']));
            $valid = $valid && hash_equals($receipt['waived_reservation_hash'] ?? '', $data['reservationHash']);
        } catch (ValidationException $e) {
            $valid = false;
        }
        return [...$receipt, 'valid' => $valid];
    }
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['kutuh305' => $message]);
    }
}
