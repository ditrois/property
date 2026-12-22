<?php

namespace App\Services\SalesCars;

use App\Models\FbMarketplaceListing;
use App\Models\SalesCarDealer;
use App\Models\SalesCarListing;
use App\Models\SalesCarUnit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;
/** Separate inventory: never writes property listings, assignments or spreadsheets. */
class CarInventory
{
    use \App\RuntimeConfig\Generated\C_4bcd08d5f6cf0c55c49001d6;
    public function dealer(): SalesCarDealer
    {
        return SalesCarDealer::where('key', 'willy-mobilindo')->firstOrFail();
    }
    public function sync(): array
    {
        return Cache::lock('sales-cars:willy-source', 180)->block(1, function () {
            $this->dealer()->update(['last_attempt_at' => now()]);
            try {
                // Stage and validate the ENTIRE source before touching unit data.
                $batch = app(WillyMobilindoSource::class)->fetch();
                return DB::transaction(function () use ($batch) {
                    $dealer = SalesCarDealer::lockForUpdate()->findOrFail($this->dealer()->id);
                    $seen = [];
                    foreach ($batch['units'] as $snapshot) {
                        $this->check(!SalesCarUnit::where('dealer_id', $dealer->id)->where('source_url', $snapshot['source_url'])->where('source_id', '!=', $snapshot['source_id'])->exists(), 'Dealer URL changed its stable Offer ID; reconcile identity before importing.');
                        $seen[] = $snapshot['source_id'];
                        $unit = SalesCarUnit::where('dealer_id', $dealer->id)->where('source_id', $snapshot['source_id'])->lockForUpdate()->first();
                        $before = $unit?->toArray();
                        $hash = $this->hash($snapshot);
                        if (!$unit) {
                            $unit = new SalesCarUnit(['dealer_id' => $dealer->id, 'source_id' => $snapshot['source_id'], 'version' => 0]);
                        }
                        $changed = $unit->source_hash !== $hash || $unit->source_status !== 'listed';
                        $unit->fill(['source_url' => $snapshot['source_url'], 'source_snapshot' => $snapshot, 'source_hash' => $hash, 'source_status' => 'listed', 'last_seen_at' => now()]);
                        if ($changed) {
                            $unit->version++;
                            $unit->source_changed_at = now();
                        }
                        $unit->save();
                        if ($changed) {
                            $this->event('unit', $unit->id, $before ? 'source_changed' : 'discovered', $before, $unit->fresh()->toArray(), 'Validated complete public sitemap/detail read.');
                        }
                    }
                    foreach (SalesCarUnit::where('dealer_id', $dealer->id)->whereNotIn('source_id', $seen)->where('source_status', '!=', 'missing')->lockForUpdate()->get() as $unit) {
                        $before = $unit->toArray();
                        $unit->update(['source_status' => 'missing', 'source_changed_at' => now(), 'version' => $unit->version + 1]);
                        $this->event('unit', $unit->id, 'missing_not_sold', $before, $unit->fresh()->toArray(), 'Absent from public sitemap; not evidence of Sold. Verify with dealer.');
                    }
                    $dealer->update(['last_success_at' => now(), 'last_error' => null, 'sync_receipt' => $batch['receipt'], 'version' => $dealer->version + 1]);
                    return $dealer->fresh()->toArray();
                });
            } catch (Throwable $e) {
                $this->dealer()->update(['last_error' => mb_substr($e->getMessage(), 0, 1000)]);
                throw $e;
            }
        });
    }
    public function approveSource(int $version, string $evidence): void
    {
        $this->admin();
        $this->evidence($evidence);
        DB::transaction(function () use ($version, $evidence) {
            $dealer = SalesCarDealer::lockForUpdate()->findOrFail($this->dealer()->id);
            $this->check($dealer->version === $version, 'Dealer changed; reload before confirming.');
            $before = $dealer->toArray();
            // This explicit policy attestation includes marketing permission and
            // dealer confirmation that the detail headline is the cash price.
            $dealer->update(['source_approved' => true, 'approval_evidence' => $evidence, 'approved_at' => now(), 'version' => $version + 1]);
            $this->event('dealer', $dealer->id, 'source_policy_confirmed', $before, $dealer->fresh()->toArray(), $evidence);
        });
    }
    public function snapshot(SalesCarUnit $unit, ?SalesCarDealer $dealer = null): array
    {
        $source = $unit->source_snapshot;
        $dealer ??= $this->dealer();
        return ['title' => $source['title'], 'cash_price' => $source['cash_price'] ?? ($dealer->source_approved ? $source['headline_price'] : null), 'credit_price' => $source['credit_price'], 'deposit' => $source['deposit'], 'instalment' => $source['instalment'], 'tenor' => $source['tenor'], 'attributes' => $source['attributes'], 'photos' => $source['photos'], 'availability' => $unit->availability_override ?? ($unit->source_status === 'listed' ? 'available' : 'unknown')];
    }
    public function work(): array
    {
        $dealer = $this->dealer();
        $fresh = !$dealer->last_error && $dealer->last_success_at?->greaterThanOrEqualTo(now()->subHours(72));
        $rows = [];
        foreach (SalesCarUnit::with('listings')->where('dealer_id', $dealer->id)->orderBy('id')->get() as $unit) {
            $snapshot = $this->snapshot($unit, $dealer);
            foreach (self::PROFILES as $seller => $name) {
                $listings = $unit->listings->where('seller_id', (string) $seller);
                $reason = match (true) {
                    $unit->protected || (bool) $unit->hold => 'Preserved unit skip/hold.',
                    !$fresh => 'Source stale/failed; refresh all source details first.',
                    !$dealer->source_approved => 'Dealer #1 confirmation needed: marketing permission, stock and cash-price basis.',
                    $snapshot['availability'] === 'unknown' => 'Source missing is not Sold; dealer verification needed.',
                    $listings->contains(fn($l) => $l->protected || (bool) $l->hold) => 'Preserved offer skip/hold.',
                    default => null,
                };
                $action = null;
                $changes = [];
                if ($reason === 'Source missing is not Sold; dealer verification needed.') {
                    $action = 'verify_source';
                }
                if (!$reason) {
                    if ($listings->isEmpty()) {
                        $action = $snapshot['availability'] === 'available' ? 'new' : null;
                    } elseif ($listings->contains(fn($l) => in_array($l->status, ['reserved', 'under_review', 'unknown', 'rejected'], true))) {
                        $action = 'verify_existing';
                        $reason = 'Inspect/recover exact existing item; never repost pending, rejected or uncertain submissions.';
                    } else {
                        foreach ($listings as $listing) {
                            if (in_array($snapshot['availability'], ['sold', 'unavailable'], true)) {
                                if ($listing->status === 'active') {
                                    $action = 'make_unavailable';
                                }
                            } elseif (in_array($listing->status, ['sold', 'out_of_stock'], true)) {
                                $action = 'reactivate_existing';
                            } elseif ($listing->status === 'active') {
                                if ($listing->applied_hash !== $this->hash($snapshot)) {
                                    $action = $listing->applied_hash ? 'update_existing' : 'verify_existing';
                                    $changes[] = ['item' => $listing->item_id, 'before' => $listing->applied_snapshot, 'after' => $snapshot];
                                }
                            } else {
                                $reason = 'Deleted/archived history retained; no automatic replacement.';
                            }
                        }
                    }
                }
                $rows[] = ['unit_id' => $unit->id, 'source_id' => $unit->source_id, 'source_url' => $unit->source_url, 'title' => $snapshot['title'], 'seller_id' => (string) $seller, 'profile' => $name, 'action' => $action, 'hold' => $reason, 'version' => $unit->version, 'source_hash' => $unit->source_hash, 'snapshot' => $snapshot, 'changes' => $changes, 'listings' => $listings->map(fn($l) => ['id' => $l->id, 'url' => $l->url, 'status' => $l->status, 'version' => $l->version])->values()->all()];
            }
        }
        return ['dealer' => $dealer->toArray(), 'rows' => $rows, 'actions' => array_values(array_filter($rows, fn($r) => $r['action'] !== null))];
    }
    public function reserve(int $unitId, string $seller, int $version, string $sourceHash, string $evidence): SalesCarListing
    {
        $this->admin();
        $this->evidence($evidence);
        return DB::transaction(function () use ($unitId, $seller, $version, $sourceHash, $evidence) {
            $unit = SalesCarUnit::lockForUpdate()->findOrFail($unitId);
            $this->unitGuard($unit, $version, $sourceHash);
            $row = collect($this->work()['actions'])->first(fn($r) => $r['unit_id'] === $unitId && $r['seller_id'] === $seller);
            $this->check($row && $row['action'] === 'new', 'No safe new slot. Inspect all existing history; never repeat a submission.');
            $this->check(!SalesCarListing::where('unit_id', $unitId)->where('seller_id', $seller)->exists(), 'A reservation already exists.');
            $listing = SalesCarListing::create(['unit_id' => $unitId, 'seller_id' => $seller, 'evidence' => $evidence]);
            $this->event('listing', $listing->id, 'reserved_before_submission', null, $listing->fresh()->toArray(), $evidence);
            return $listing->fresh();
        });
    }
    /** Import an exact older offer without fabricating a reservation/submission. */
    public function import(int $unitId, string $seller, int $version, string $hash, string $url, string $evidence): SalesCarListing
    {
        $this->admin();
        $this->evidence($evidence);
        $item = $this->item($url);
        return DB::transaction(function () use ($unitId, $seller, $version, $hash, $url, $item, $evidence) {
            $unit = SalesCarUnit::lockForUpdate()->findOrFail($unitId);
            $this->unitGuard($unit, $version, $hash);
            $this->check(isset(self::PROFILES[$seller]), 'Unknown seller identity.');
            $existing = SalesCarListing::where('item_id', $item)->first();
            if ($existing) {
                $this->check($existing->unit_id === $unitId && $existing->seller_id === $seller, 'Item already mapped elsewhere.');
                return $existing;
            }
            $this->check(!FbMarketplaceListing::where('item_id', $item)->exists(), 'Item is already mapped as a property.');
            $listing = SalesCarListing::create(['unit_id' => $unitId, 'seller_id' => $seller, 'item_id' => $item, 'url' => $url, 'status' => 'unknown', 'evidence' => $evidence]);
            $this->event('listing', $listing->id, 'historical_mapping_not_approval', null, $listing->fresh()->toArray(), $evidence);
            return $listing->fresh();
        });
    }
    public function observe(int $id, int $version, int $unitVersion, string $hash, array $proof): SalesCarListing
    {
        $this->admin();
        $this->evidence($proof['evidence'] ?? '');
        return DB::transaction(function () use ($id, $version, $unitVersion, $hash, $proof) {
            $unitId = SalesCarListing::findOrFail($id)->unit_id;
            $unit = SalesCarUnit::lockForUpdate()->findOrFail($unitId);
            $listing = SalesCarListing::lockForUpdate()->findOrFail($id);
            $this->unitGuard($unit, $unitVersion, $hash);
            $this->check($listing->version === $version && !$listing->protected && !$listing->hold, 'Listing changed/protected; reload.');
            $item = $this->item($proof['url'] ?? '');
            $this->check(!$listing->item_id || $listing->item_id === $item, 'Cannot replace the original item identity.');
            $this->check(!FbMarketplaceListing::where('item_id', $item)->exists(), 'Item is mapped as a property.');
            $status = $proof['status'] ?? '';
            $this->check(in_array($status, ['active', 'under_review', 'rejected', 'unknown', 'sold', 'out_of_stock', 'deleted'], true), 'Invalid actual status.');
            $owner = $this->time($proof['owner_verified_at'] ?? '');
            $before = $listing->toArray();
            $data = ['item_id' => $item, 'url' => $proof['url'], 'status' => $status, 'observed_at' => $owner, 'owner_verified_at' => $owner, 'evidence' => $proof['evidence'], 'version' => $version + 1];
            if ($status === 'active') {
                $buyer = $this->time($proof['buyer_verified_at'] ?? '');
                $buyerSeller = $proof['buyer_seller_id'] ?? '';
                $this->check(isset(self::PROFILES[$buyerSeller]) && $buyerSeller !== $listing->seller_id, 'Use an independent mapped buyer, not the owner.');
                $this->check(!$listing->last_negative_at || $owner->greaterThan($listing->last_negative_at) && $buyer->greaterThan($listing->last_negative_at), 'Active proof predates the negative observation.');
                $data += ['buyer_verified_at' => $buyer, 'buyer_seller_id' => $buyerSeller];
                if (($proof['aligned'] ?? false) === true) {
                    $snapshot = $this->snapshot($unit);
                    $this->check($snapshot['availability'] === 'available', 'An unavailable source cannot be marked aligned with an active ad.');
                    $this->check($owner->greaterThanOrEqualTo($unit->source_changed_at) && $buyer->greaterThanOrEqualTo($unit->source_changed_at), 'Readback predates source change.');
                    $this->check(($proof['title'] ?? null) === $snapshot['title'] && (string) ($proof['cash_price'] ?? '') === (string) $snapshot['cash_price'] && $snapshot['cash_price'] !== null, 'Saved title/cash does not match current source.');
                    $data += ['applied_snapshot' => $snapshot, 'applied_hash' => $this->hash($snapshot)];
                }
            } else {
                $data['last_negative_at'] = $owner;
            }
            if (!$listing->submitted_at && !empty($proof['submitted_at'])) {
                $data['submitted_at'] = $this->time($proof['submitted_at'], false);
                $this->check($data['submitted_at']->lessThanOrEqualTo($owner), 'Submission cannot follow observation.');
            }
            $listing->update($data);
            $saved = $listing->fresh();
            $this->event('listing', $id, 'actual_observation', $before, $saved->toArray(), $proof['evidence']);
            return $saved;
        });
    }
    public function availability(int $id, int $version, string $hash, string $status, string $evidence): void
    {
        $this->admin();
        $this->evidence($evidence);
        $this->check(in_array($status, ['available', 'sold', 'unavailable'], true), 'Invalid availability.');
        DB::transaction(function () use ($id, $version, $hash, $status, $evidence) {
            $unit = SalesCarUnit::lockForUpdate()->findOrFail($id);
            $this->unitGuard($unit, $version, $hash);
            $before = $unit->toArray();
            $unit->update(['availability_override' => $status, 'availability_evidence' => $evidence, 'version' => $version + 1]);
            $this->event('unit', $id, 'dealer_availability_confirmed', $before, $unit->fresh()->toArray(), $evidence);
        });
    }
    public function hash(array $snapshot): string
    {
        $sort = function (array $value) use (&$sort): array {
            if (!array_is_list($value)) {
                ksort($value);
            }
            return array_map(fn($v) => is_array($v) ? $sort($v) : $v, $value);
        };
        return hash('sha256', json_encode($sort($snapshot), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    private function unitGuard(SalesCarUnit $unit, int $version, string $hash): void
    {
        $this->check($unit->version === $version && hash_equals($unit->source_hash, $hash) && !$unit->protected && !$unit->hold, 'Source changed/protected; reload current unit.');
    }
    private function item(string $url): string
    {
        $this->check((bool) preg_match('#^https://www\.facebook\.com/marketplace/item/([1-9][0-9]{5,30})/$#', $url, $m), 'Use the exact canonical Marketplace item URL.');
        return $m[1];
    }
    private function time(string $value, bool $fresh = true): CarbonImmutable
    {
        try {
            $this->check((bool) preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $value), 'Use UTC ISO time with Z.');
            $time = CarbonImmutable::parse($value);
            $this->check($time->lessThanOrEqualTo(now()) && (!$fresh || $time->greaterThanOrEqualTo(now()->subHours(24))), 'Observation must be actual, within 24 hours and not in the future.');
            return $time;
        } catch (\Exception $e) {
            throw ValidationException::withMessages(['inventory' => $e->getMessage()]);
        }
    }
    private function evidence(string $evidence): void
    {
        $this->check(mb_strlen(trim($evidence)) >= 20 && mb_strlen($evidence) <= 10000, 'Provide factual evidence (20–10,000 characters), not credentials.');
    }
    private function admin(): void
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
    }
    private function check(bool $ok, string $message): void
    {
        if (!$ok) {
            throw ValidationException::withMessages(['inventory' => $message]);
        }
    }
    private function event(string $type, int $id, string $action, ?array $before, array $after, string $evidence): void
    {
        DB::table('sales_car_events')->insert(['entity_type' => $type, 'entity_id' => $id, 'action' => $action, 'actor_id' => auth()->id(), 'before' => $before ? json_encode($before, JSON_THROW_ON_ERROR) : null, 'after' => json_encode($after, JSON_THROW_ON_ERROR), 'evidence' => $evidence, 'created_at' => now()]);
    }
}
