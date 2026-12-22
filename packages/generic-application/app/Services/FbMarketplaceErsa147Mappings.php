<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
/** Later exact owner decision, not a general accepted-exception import bypass. */
class FbMarketplaceErsa147Mappings
{
    use \App\RuntimeConfig\Generated\C_fdc2bcef683d56c0a7bc81a6;
    private function hash(array $value): string
    {
        return app(FbMarketplaceHistoricalBaselines::class)->hash($value);
    }
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['ersa147' => $message]);
    }
    public function receipt(): ?array
    {
        return RecurringIssueState::where('key', self::KEY)->first()?->payload;
    }
    private function inputs(): array
    {
        $property = Property::withTrashed()->find(147);
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->first();
        $cutover = RecurringIssueState::where('key', FbMarketplaceWorkflow::IMPORT_KEY)->first();
        if (!$property || $property->trashed() || $property->status !== 'Published' || $property->hide_price || !$archive || !$cutover) {
            $this->fail('Published source147 and original archive/cutover required.');
        }
        $records = [];
        foreach (self::ITEMS as $key => $item) {
            $matches = collect($archive->payload['marketplace_sheet_reconciliation']['records'] ?? [])->filter(fn($r) => ($r['seller_id'] ?? null) === self::SELLER && ($r['item_id'] ?? null) === $item);
            if ($matches->count() !== 1) {
                $this->fail(\App\Support\RuntimePolicy::text('extension.texts.T_74e54804a809c21afd43a061'));
            }
            $record = $matches->first();
            if (($record['property_id'] ?? null) !== null || ($record['accepted_exception'] ?? false) !== true || ($record['permanent_skip'] ?? false) || ($record['status'] ?? null) !== 'active' || ($record['marketplace_url'] ?? null) !== 'https://www.facebook.com/marketplace/item/' . $item . '/') {
                $this->fail('Original accepted exception changed; do not overwrite mappings or revoke skips.');
            }
            $records[$key] = $record;
        }
        return compact('property', 'archive', 'cutover', 'records');
    }
    public function preview(array $proof): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        $d = $this->inputs();
        if (FbMarketplaceListing::whereIn('item_id', array_values(self::ITEMS))->exists()) {
            $this->fail('Exact native identity already exists; never overwrite or duplicate it.');
        }
        $times = [];
        foreach (self::ITEMS as $key => $item) {
            foreach (['owner', 'buyer'] as $side) {
                $field = $key . '_' . $side . '_at';
                validator($proof, [$field => 'required|date'])->validate();
                $at = CarbonImmutable::parse($proof[$field]);
                if ($at->isFuture() || $at->lt(now()->subDay())) {
                    $this->fail('Actual exact owner and independent NiWayan buyer checks required within24h.');
                }
                $times[$field] = $at->toIso8601String();
            }
        }
        $plan = ['policy' => self::KEY, 'property_id' => 147, 'seller_id' => self::SELLER, 'buyer_seller_id' => self::BUYER, 'authority' => self::AUTHORITY, 'records' => $d['records'], 'proof' => $times, 'archive_hash' => $this->hash($d['archive']->payload), 'cutover_hash' => $this->hash($d['cutover']->payload), 'source_hash' => $this->hash(app(FbMarketplaceWorkflow::class)->snapshot($d['property'])), 'native_before_hash' => $this->hash(FbMarketplaceListing::orderBy('id')->get()->map->toArray()->all()), 'native_insert_count' => 3, 'external_writes' => 0, 'archive_changes' => 0, 'other_profile_changes' => 0, 'new_posting_slots' => 0, 'baseline_certifications' => 0];
        $plan['fingerprint'] = $this->hash($plan);
        return $plan;
    }
    public function apply(array $proof, string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return DB::transaction(function () use ($proof, $fingerprint) {
            Property::withTrashed()->lockForUpdate()->findOrFail(147);
            RecurringIssueState::whereIn('key', ['marketplace-properties', FbMarketplaceWorkflow::IMPORT_KEY, self::KEY])->orderBy('key')->lockForUpdate()->get();
            FbMarketplaceListing::orderBy('id')->lockForUpdate()->get();
            if ($existing = $this->receipt()) {
                if (!hash_equals($existing['fingerprint'], $fingerprint)) {
                    $this->fail('Immutable exact receipt; no reset/retarget.');
                }
                return $existing;
            }
            $plan = $this->preview($proof);
            if (!hash_equals($plan['fingerprint'], $fingerprint)) {
                $this->fail('Preview/source/archive/native changed; no writes.');
            }
            $created = [];
            foreach (self::ITEMS as $key => $item) {
                $row = FbMarketplaceListing::create(['property_id' => 147, 'seller_id' => self::SELLER, 'item_id' => $item, 'url' => 'https://www.facebook.com/marketplace/item/' . $item . '/', 'status' => 'active', 'protected' => true, 'legacy' => true, 'approval_verified' => true, 'baseline_verified' => false, 'source_snapshot' => null, 'submitted_at' => null, 'observed_at' => now(), 'owner_verified_at' => CarbonImmutable::parse($plan['proof'][$key . '_owner_at'])->setTimezone(config('app.timezone')), 'buyer_verified_at' => CarbonImmutable::parse($plan['proof'][$key . '_buyer_at'])->setTimezone(config('app.timezone')), 'buyer_seller_id' => self::BUYER, 'legacy_payload' => ['scoped_receipt' => self::KEY, 'accepted_exception' => true, 'original' => $plan['records'][$key]], 'evidence' => self::GUIDANCE . ' Authority:' . self::AUTHORITY . '; actual proof:' . json_encode($plan['proof'], JSON_THROW_ON_ERROR)]);
                DB::table('fb_marketplace_listing_events')->insert(['listing_id' => $row->id, 'actor_id' => auth()->id(), 'kind' => 'scoped_accepted_history_mapping', 'before' => null, 'after' => json_encode($row->fresh()->toArray(), JSON_THROW_ON_ERROR), 'created_at' => now()]);
                $created[] = $row->id;
            }
            RecurringIssueState::create(['key' => self::KEY, 'payload' => [...$plan, 'created_ids' => $created, 'applied_at' => now()->toIso8601String(), 'actor_id' => auth()->id()]]);
            if (!$this->policy()['valid']) {
                $this->fail('Exact persisted proof readback invalid; roll back all three mappings.');
            }
            return $this->receipt();
        });
    }
    public function policy(): ?array
    {
        if (!$receipt = $this->receipt()) {
            return null;
        }
        $unsigned = $receipt;
        unset($unsigned['fingerprint'], $unsigned['created_ids'], $unsigned['applied_at'], $unsigned['actor_id']);
        $valid = ($receipt['policy'] ?? null) === self::KEY && ($receipt['property_id'] ?? null) === 147 && ($receipt['seller_id'] ?? null) === self::SELLER && ($receipt['buyer_seller_id'] ?? null) === self::BUYER && hash_equals($this->hash($unsigned), $receipt['fingerprint'] ?? '') && count($receipt['created_ids'] ?? []) === 3;
        try {
            $d = $this->inputs();
            $valid = $valid && hash_equals($receipt['archive_hash'], $this->hash($d['archive']->payload)) && hash_equals($receipt['cutover_hash'], $this->hash($d['cutover']->payload));
        } catch (ValidationException $e) {
            $valid = false;
        }
        foreach (array_keys(self::ITEMS) as $i => $key) {
            $row = FbMarketplaceListing::find($receipt['created_ids'][$i] ?? 0);
            $valid = $valid && $row && $row->property_id === 147 && $row->seller_id === self::SELLER && $row->item_id === self::ITEMS[$key] && $row->url === 'https://www.facebook.com/marketplace/item/' . self::ITEMS[$key] . '/' && $row->protected && $row->legacy && $row->status === 'active' && $row->approval_verified && !$row->baseline_verified && $row->source_snapshot === null && $row->submitted_at === null && $row->buyer_seller_id === self::BUYER && ($row->legacy_payload['scoped_receipt'] ?? null) === self::KEY && ($row->legacy_payload['accepted_exception'] ?? false) === true && hash_equals($this->hash($row->legacy_payload['original'] ?? []), $this->hash($receipt['records'][$key])) && $row->owner_verified_at?->equalTo(CarbonImmutable::parse($receipt['proof'][$key . '_owner_at'])) && $row->buyer_verified_at?->equalTo(CarbonImmutable::parse($receipt['proof'][$key . '_buyer_at']));
        }
        return [...$receipt, 'valid' => (bool) $valid];
    }
}
