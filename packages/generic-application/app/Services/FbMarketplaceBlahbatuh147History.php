<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
/** Owner-scoped reconciliation only; never changes Facebook or the immutable archive. */
class FbMarketplaceBlahbatuh147History
{
    use \App\RuntimeConfig\Generated\C_efdfd4d958f9b411bb3f0aeb;
    private function hash(array $value): string
    {
        return app(FbMarketplaceHistoricalBaselines::class)->hash($value);
    }
    public function receipt(string $kind): ?array
    {
        return RecurringIssueState::where('key', self::KEYS[$kind] ?? $this->fail('Unknown exact decision.'))->first()?->payload;
    }
    private function inputs(string $kind): array
    {
        if (!isset(self::KEYS[$kind])) {
            $this->fail('Unknown exact decision.');
        }
        $property = Property::withTrashed()->find(147);
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->first();
        $cutover = RecurringIssueState::where('key', FbMarketplaceWorkflow::IMPORT_KEY)->first();
        if (!$property || $property->trashed() || $property->status !== 'Published' || $property->hide_price || !$archive || !$cutover) {
            $this->fail('Source147 Published and complete archive/cutover required.');
        }
        $assignments = collect($archive->payload['assignments'] ?? []);
        $records = [];
        $pick = function (string $account, string $date) use ($assignments): array {
            $matches = $assignments->filter(fn($a) => ($a['property_id'] ?? null) === 147 && ($a['account'] ?? null) === $account && ($a['date'] ?? null) === $date);
            if ($matches->count() !== 1) {
                $this->fail('Exact archive assignment missing or ambiguous.');
            }
            return $matches->first();
        };
        if ($kind === 'ni') {
            foreach (self::PAIRS as $key => $pair) {
                $a = $pick('Devi Property Bali', $pair['date']);
                if (($a['marketplace_url'] ?? null) !== $this->url($pair['archive_item']) || ($a['status'] ?? null) !== 'published' || ($a['approval_status'] ?? null) !== 'approved') {
                    $this->fail('Exact Ni archive identity changed.');
                }
                $matches = collect($archive->payload['marketplace_sheet_reconciliation']['records'] ?? [])->filter(fn($r) => ($r['seller_id'] ?? null) === self::NI && ($r['item_id'] ?? null) === $pair['item']);
                if ($matches->count() !== 1) {
                    $this->fail('Exact original accepted mapping row missing/ambiguous.');
                }
                $r = $matches->first();
                if (($r['property_id'] ?? null) !== null || ($r['accepted_exception'] ?? false) !== true || ($r['permanent_skip'] ?? false) || ($r['marketplace_url'] ?? null) !== $this->url($pair['item'])) {
                    $this->fail('Original accepted exception changed; never revoke a skip or overwrite a mapping.');
                }
                $records[$key] = ['assignment' => $a, 'accepted_record' => $r];
            }
        } else {
            $july = $pick(\App\Support\RuntimePolicy::text('extension.texts.T_ee0d440fbd4ee292b501c90a'), '2026-07-28');
            $august = $pick(\App\Support\RuntimePolicy::text('extension.texts.T_ee0d440fbd4ee292b501c90a'), '2026-08-10');
            if (($july['status'] ?? null) !== 'published' || ($july['approval_status'] ?? null) !== 'approved' || ($july['assigned_at'] ?? null) !== '2026-07-28T00:01:43.301Z' || ($july['published_at'] ?? null) !== '2026-07-28T11:49:59.362Z' || filled($july['marketplace_url'] ?? null) || filled($july['url'] ?? null) || ($august['status'] ?? null) !== 'assigned' || ($august['approval_status'] ?? null) !== 'pending' || ($august['assigned_at'] ?? null) !== '2026-08-09T23:29:57.685Z' || filled($august['marketplace_url'] ?? null) || filled($august['url'] ?? null) || filled($august['submitted_at'] ?? null) || filled($august['published_at'] ?? null)) {
                $this->fail('Exact Pakyan July/August archive changed; do not release other history.');
            }
            $records = compact('july', 'august');
        }
        return compact('property', 'archive', 'cutover', 'records');
    }
    public function preview(string $kind, array $proof = []): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        $d = $this->inputs($kind);
        $ids = $kind === 'ni' ? [...array_column(self::PAIRS, 'item'), ...array_column(self::PAIRS, 'archive_item')] : [self::PAK_ITEM];
        if (FbMarketplaceListing::whereIn('item_id', $ids)->exists()) {
            $this->fail('Native identity already exists; reconcile it, never overwrite or duplicate.');
        }
        $times = [];
        if ($kind === 'ni') {
            foreach (self::PAIRS as $key => $pair) {
                foreach (['owner', 'buyer'] as $side) {
                    $field = $key . '_' . $side . '_at';
                    validator($proof, [$field => 'required|date'])->validate();
                    $at = CarbonImmutable::parse($proof[$field]);
                    if ($at->isFuture() || $at->lt(now()->subDay())) {
                        $this->fail('Actual fresh owner and independent Pakyan buyer checks required within24hours.');
                    }
                    $times[$field] = $at->toIso8601String();
                }
            }
        }
        $plan = ['policy' => self::KEYS[$kind], 'kind' => $kind, 'property_id' => 147, 'authority' => self::AUTHORITY, 'records' => $d['records'], 'proof' => $times, 'archive_hash' => $this->hash($d['archive']->payload), 'cutover_hash' => $this->hash($d['cutover']->payload), 'source_hash' => $this->hash(app(FbMarketplaceWorkflow::class)->snapshot($d['property'])), 'native_before_hash' => $this->hash(FbMarketplaceListing::orderBy('id')->get()->map->toArray()->all()), 'native_insert_count' => $kind === 'ni' ? 2 : 1, 'active_target' => 3, 'historical_ceiling' => 3, 'archive_changes' => 0, 'external_writes' => 0, 'other_profile_changes' => 0];
        $plan['fingerprint'] = $this->hash($plan);
        return $plan;
    }
    public function apply(string $kind, array $proof, string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return DB::transaction(function () use ($kind, $proof, $fingerprint) {
            Property::withTrashed()->lockForUpdate()->findOrFail(147);
            RecurringIssueState::whereIn('key', ['marketplace-properties', FbMarketplaceWorkflow::IMPORT_KEY, self::KEYS[$kind] ?? 'invalid'])->orderBy('key')->lockForUpdate()->get();
            FbMarketplaceListing::orderBy('id')->lockForUpdate()->get();
            if ($existing = $this->receipt($kind)) {
                if (!hash_equals($existing['fingerprint'], $fingerprint)) {
                    $this->fail('Immutable receipt; no repeat/reset or retargeting.');
                }
                return $existing;
            }
            $plan = $this->preview($kind, $proof);
            if (!hash_equals($plan['fingerprint'], $fingerprint)) {
                $this->fail('Preview/source/archive/native rows changed; reload and review.');
            }
            $created = [];
            $targets = $kind === 'ni' ? self::PAIRS : ['august' => ['item' => self::PAK_ITEM]];
            foreach ($targets as $key => $pair) {
                $row = FbMarketplaceListing::create(['property_id' => 147, 'seller_id' => $kind === 'ni' ? self::NI : self::PAK, 'item_id' => $pair['item'], 'url' => $this->url($pair['item']), 'status' => $kind === 'ni' ? 'active' : 'deleted', 'protected' => $kind === 'ni', 'legacy' => true, 'approval_verified' => $kind === 'ni', 'baseline_verified' => false, 'source_snapshot' => null, 'observed_at' => now(), 'submitted_at' => null, 'owner_verified_at' => $kind === 'ni' ? CarbonImmutable::parse($plan['proof'][$key . '_owner_at'])->setTimezone(config('app.timezone')) : null, 'buyer_verified_at' => $kind === 'ni' ? CarbonImmutable::parse($plan['proof'][$key . '_buyer_at'])->setTimezone(config('app.timezone')) : null, 'buyer_seller_id' => $kind === 'ni' ? self::PAK : null, 'legacy_payload' => ['scoped_receipt' => self::KEYS[$kind], 'accepted_exception' => $kind === 'ni', 'basis' => $kind === 'ni' ? 'owner_authorized_exact_mapping_fresh_owner_buyer' : 'owner_reported_not_platform_verified', 'original' => $plan['records'][$key]], 'evidence' => self::GUIDANCE . ' Authority:' . self::AUTHORITY . '; proof:' . json_encode($plan['proof'], JSON_THROW_ON_ERROR) . '; no Facebook action, no baseline certification.']);
                DB::table('fb_marketplace_listing_events')->insert(['listing_id' => $row->id, 'actor_id' => auth()->id(), 'kind' => $kind === 'ni' ? 'scoped_accepted_history_mapping' : 'owner_reported_deletion', 'before' => null, 'after' => json_encode($row->fresh()->toArray(), JSON_THROW_ON_ERROR), 'created_at' => now()]);
                $created[] = $row->id;
            }
            RecurringIssueState::create(['key' => self::KEYS[$kind], 'payload' => [...$plan, 'created_ids' => $created, 'applied_at' => now()->toIso8601String(), 'actor_id' => auth()->id()]]);
            return $this->receipt($kind);
        });
    }
    public function policy(string $kind): ?array
    {
        if (!$receipt = $this->receipt($kind)) {
            return null;
        }
        $unsigned = $receipt;
        unset($unsigned['fingerprint'], $unsigned['created_ids'], $unsigned['applied_at'], $unsigned['actor_id']);
        $valid = ($receipt['policy'] ?? null) === self::KEYS[$kind] && ($receipt['property_id'] ?? null) === 147 && ($receipt['active_target'] ?? null) === 3 && ($receipt['historical_ceiling'] ?? null) === 3 && hash_equals($this->hash($unsigned), $receipt['fingerprint'] ?? '');
        try {
            $d = $this->inputs($kind);
            $valid = $valid && hash_equals($receipt['archive_hash'], $this->hash($d['archive']->payload)) && hash_equals($receipt['cutover_hash'], $this->hash($d['cutover']->payload));
        } catch (ValidationException $e) {
            $valid = false;
        }
        $items = $kind === 'ni' ? array_column(self::PAIRS, 'item') : [self::PAK_ITEM];
        $valid = $valid && count($receipt['created_ids'] ?? []) === count($items);
        foreach ($items as $i => $item) {
            $r = FbMarketplaceListing::find($receipt['created_ids'][$i] ?? 0);
            $valid = $valid && $r && $r->property_id === 147 && $r->item_id === $item && $r->url === $this->url($item) && $r->seller_id === ($kind === 'ni' ? self::NI : self::PAK) && $r->legacy && $r->status === ($kind === 'ni' ? 'active' : 'deleted') && $r->protected === ($kind === 'ni') && $r->approval_verified === ($kind === 'ni') && ($r->legacy_payload['scoped_receipt'] ?? null) === self::KEYS[$kind];
            if ($kind === 'ni' && $r) {
                $pairKey = array_keys(self::PAIRS)[$i];
                $valid = $valid && $r->buyer_seller_id === self::PAK && $r->owner_verified_at && $r->buyer_verified_at && $r->owner_verified_at->equalTo(CarbonImmutable::parse($receipt['proof'][$pairKey . '_owner_at'])) && $r->buyer_verified_at->equalTo(CarbonImmutable::parse($receipt['proof'][$pairKey . '_buyer_at'])) && !$r->baseline_verified && $r->source_snapshot === null && $r->submitted_at === null && ($r->legacy_payload['accepted_exception'] ?? false) === true && hash_equals($this->hash($r->legacy_payload['original'] ?? []), $this->hash($receipt['records'][$pairKey]));
            }
        }
        return [...$receipt, 'valid' => (bool) $valid];
    }
    private function url(string $item): string
    {
        return 'https://www.facebook.com/marketplace/item/' . $item . '/';
    }
    /** Repair only this writer's original two unmodified UTC-input observations. */
    public function previewTimeRepair(): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        $receipt = $this->receipt('ni');
        $d = $this->inputs('ni');
        if (!$receipt || $this->policy('ni')['valid'] || count($receipt['created_ids'] ?? []) !== 2) {
            $this->fail('Only existing invalid exact Ni147 receipt can require UTC normalization.');
        }
        $unsigned = $receipt;
        unset($unsigned['fingerprint'], $unsigned['created_ids'], $unsigned['applied_at'], $unsigned['actor_id']);
        if (!hash_equals($this->hash($unsigned), $receipt['fingerprint']) || !hash_equals($receipt['archive_hash'], $this->hash($d['archive']->payload)) || !hash_equals($receipt['cutover_hash'], $this->hash($d['cutover']->payload))) {
            $this->fail('Mapping receipt/archive changed; timestamp repair cannot override it.');
        }
        $rows = [];
        foreach (self::PAIRS as $key => $pair) {
            $row = FbMarketplaceListing::where('item_id', $pair['item'])->firstOrFail();
            $events = DB::table('fb_marketplace_listing_events')->where('listing_id', $row->id)->get();
            if (!in_array($row->id, $receipt['created_ids'], true) || $row->property_id !== 147 || $row->seller_id !== self::NI || !$row->protected || $row->version !== 1 || $events->count() !== 1 || $events[0]->kind !== 'scoped_accepted_history_mapping' || !hash_equals($this->hash($row->toArray()), $this->hash(json_decode($events[0]->after, true, flags: JSON_THROW_ON_ERROR)))) {
                $this->fail('Only untouched original writer output can be normalized; preserve concurrent changes.');
            }
            $correct = [];
            foreach (['owner', 'buyer'] as $side) {
                $at = CarbonImmutable::parse($receipt['proof'][$key . '_' . $side . '_at']);
                $field = $side . '_verified_at';
                if ($row->getRawOriginal($field) !== $at->format('Y-m-d H:i:s') || $at->format('Y-m-d H:i:s') === $at->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s')) {
                    $this->fail('Timestamp does not match the exact old UTC-wall-time writer defect.');
                }
                $correct[$field] = $at->toIso8601String();
            }
            $rows[] = ['id' => $row->id, 'item' => $pair['item'], 'before_hash' => $this->hash($row->toArray()), 'correct' => $correct];
        }
        $plan = ['policy' => self::TIME_REPAIR, 'mapping_fingerprint' => $receipt['fingerprint'], 'rows' => $rows, 'archive_changes' => 0, 'external_writes' => 0, 'observed_at_changes' => 0];
        $plan['fingerprint'] = $this->hash($plan);
        return $plan;
    }
    public function applyTimeRepair(string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return DB::transaction(function () use ($fingerprint) {
            Property::lockForUpdate()->findOrFail(147);
            RecurringIssueState::whereIn('key', ['marketplace-properties', FbMarketplaceWorkflow::IMPORT_KEY, self::KEYS['ni'], self::TIME_REPAIR])->orderBy('key')->lockForUpdate()->get();
            FbMarketplaceListing::where('property_id', 147)->orderBy('id')->lockForUpdate()->get();
            if ($existing = RecurringIssueState::where('key', self::TIME_REPAIR)->first()?->payload) {
                if (!hash_equals($existing['fingerprint'], $fingerprint)) {
                    $this->fail('Timestamp repair receipt is immutable.');
                }
                return $existing;
            }
            $plan = $this->previewTimeRepair();
            if (!hash_equals($plan['fingerprint'], $fingerprint)) {
                $this->fail('Repair preview changed; no mutation.');
            }
            foreach ($plan['rows'] as $target) {
                $row = FbMarketplaceListing::findOrFail($target['id']);
                $before = $row->toArray();
                $row->update(['owner_verified_at' => CarbonImmutable::parse($target['correct']['owner_verified_at'])->setTimezone(config('app.timezone')), 'buyer_verified_at' => CarbonImmutable::parse($target['correct']['buyer_verified_at'])->setTimezone(config('app.timezone')), 'version' => 2]);
                DB::table('fb_marketplace_listing_events')->insert(['listing_id' => $row->id, 'actor_id' => auth()->id(), 'kind' => 'exact_utc_storage_normalization', 'before' => json_encode($before, JSON_THROW_ON_ERROR), 'after' => json_encode($row->fresh()->toArray(), JSON_THROW_ON_ERROR), 'created_at' => now()]);
            }
            if (!$this->policy('ni')['valid']) {
                $this->fail('Normalized exact readback invalid; roll back every correction.');
            }
            RecurringIssueState::create(['key' => self::TIME_REPAIR, 'payload' => [...$plan, 'applied_at' => now()->toIso8601String(), 'actor_id' => auth()->id()]]);
            return RecurringIssueState::where('key', self::TIME_REPAIR)->firstOrFail()->payload;
        });
    }
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['blahbatuh147' => $message]);
    }
}
