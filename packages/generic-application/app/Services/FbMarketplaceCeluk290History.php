<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
/** Exact #2345 decisions and proven identities; no Facebook/archive writer. */
class FbMarketplaceCeluk290History
{
    use \App\RuntimeConfig\Generated\C_c21e5463dcdebfa1c6e68c86;
    public const DELETED_ITEMS = [['seller_id' => self::PAK, 'property_id' => 290, 'item_id' => '1659736552382590'], ['seller_id' => self::PAK, 'property_id' => 290, 'item_id' => '4563127960600021'], ['seller_id' => self::PAK, 'property_id' => 290, 'item_id' => '27094652050210285', 'archive_only' => true]];
    public const RESERVATIONS = [self::NI => 1, self::PAK => 1];
    public const PAIRS = ['ersa_aug04' => ['item' => '1359985693001052', 'seller' => self::ERSA, 'buyer' => self::NI, 'archive_item' => '28649015651367276'], 'ni_aug06' => ['item' => '2292566444883586', 'seller' => self::NI, 'buyer' => self::ERSA, 'owner_card_date' => '2026-08-06']];
    private function hash(array $value): string
    {
        return app(FbMarketplaceHistoricalBaselines::class)->hash($value);
    }
    public function receipt(): ?array
    {
        return RecurringIssueState::where('key', self::KEY)->first()?->payload;
    }
    private function inputs(): array
    {
        $property = Property::withTrashed()->find(290);
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->first();
        if (!$property || $property->trashed() || $property->status !== 'Published' || $property->hide_price || !$archive || !RecurringIssueState::where('key', FbMarketplaceWorkflow::IMPORT_KEY)->exists()) {
            $this->fail('Published visible-price290 and complete imported archive required.');
        }
        $assignments = [];
        foreach (self::ASSIGNMENTS as $key => $definition) {
            $matches = collect($archive->payload['assignments'] ?? [])->filter(function ($a) use ($definition) {
                if (!is_array($a) || ($a['property_id'] ?? null) !== 290 || ($a['status'] ?? null) !== 'published' || ($a['approval_status'] ?? null) !== 'approved' || ($a['account'] ?? null) !== $definition['account'] || ($a['date'] ?? null) !== $definition['date'] || ($a['assigned_at'] ?? null) !== $definition['assigned_at'] || !empty($a['permanent_skip']) || !empty($a['accepted_exception']) || !empty($a['protected'])) {
                    return false;
                }
                return isset($definition['item']) ? ($a['marketplace_url'] ?? null) === $this->url($definition['item']) && blank($a['url'] ?? null) : blank($a['marketplace_url'] ?? null) && blank($a['url'] ?? null);
            });
            if ($matches->count() !== 1) {
                $this->fail('Exact290 assignment missing/changed/ambiguous/protected; retain capacity.');
            }
            $assignments[$key] = $matches->first();
        }
        $rows = [];
        foreach (self::PAIRS as $key => $pair) {
            $row = FbMarketplaceListing::where('item_id', $pair['item'])->first();
            if (!$row || $row->property_id !== 290 || $row->seller_id !== $pair['seller'] || $row->url !== $this->url($pair['item']) || $row->protected || $row->status !== 'active' || !$row->approval_verified || !$row->baseline_verified || !$row->owner_verified_at || !$row->buyer_verified_at || $row->buyer_seller_id !== $pair['buyer'] || isset($pair['archive_item']) && FbMarketplaceListing::where('item_id', $pair['archive_item'])->exists()) {
                $this->fail('Exact live290 identities/owner+buyer proof missing or conflicting; no guessed aliases.');
            }
            $rows[$key] = $row;
        }
        foreach (self::DELETED_ITEMS as $item) {
            $row = FbMarketplaceListing::where('item_id', $item['item_id'])->first();
            if (!empty($item['archive_only'])) {
                if ($row) {
                    $this->fail('Archive-only290 reference now has a native identity; reverify before reconciliation.');
                }
            } elseif (!$row || $row->property_id !== 290 || $row->seller_id !== self::PAK || $row->url !== $this->url($item['item_id']) || $row->protected || $row->status !== 'deleted' || $row->approval_verified) {
                $this->fail('Exact owner-reported deleted290 native identity changed; retain capacity.');
            }
        }
        return compact('property', 'archive', 'assignments', 'rows');
    }
    public function preview(array $proof): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        $rules = [];
        foreach (array_keys(self::PAIRS) as $key) {
            $rules[$key . '_owner_at'] = $rules[$key . '_buyer_at'] = 'required|date';
        }
        Validator::make($proof, $rules)->validate();
        $data = $this->inputs();
        $times = [];
        foreach ($data['rows'] as $key => $row) {
            foreach (['owner', 'buyer'] as $side) {
                $field = $key . '_' . $side . '_at';
                $at = CarbonImmutable::parse($proof[$field]);
                if ($at->isFuture() || $at->lt(now()->subDay()) || $at->lt($row->observed_at)) {
                    $this->fail('Fresh real original-owner/card/Edit and canonical independent-buyer checks required after saved observation.');
                }
                $times[$field] = $at->toIso8601String();
            }
        }
        $preview = ['policy' => self::KEY, 'property_id' => 290, 'authority' => self::AUTHORITY, 'pairs' => self::PAIRS, 'assignments_hash' => $this->hash($data['assignments']), 'proof' => $times, 'active_target' => 3, 'historical_ceiling' => 3, 'reconciled_reservations' => self::RESERVATIONS, 'deleted_items' => self::DELETED_ITEMS, 'source_hash' => $this->hash(app(FbMarketplaceWorkflow::class)->snapshot($data['property'])), 'archive_hash' => $this->hash($data['archive']->payload), 'native_hash' => $this->hash(FbMarketplaceListing::where('property_id', 290)->orderBy('id')->get()->map->toArray()->all()), 'native_changes' => 0, 'archive_changes' => 0, 'new_native_rows' => 0, 'external_writes' => 0, 'approval_promotions' => 0, 'facebook_deletion_verified' => false];
        $preview['fingerprint'] = $this->hash($preview);
        return $preview;
    }
    public function apply(array $proof, string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return DB::transaction(function () use ($proof, $fingerprint) {
            Property::withTrashed()->lockForUpdate()->findOrFail(290);
            RecurringIssueState::whereIn('key', ['marketplace-properties', FbMarketplaceWorkflow::IMPORT_KEY, self::KEY])->orderBy('id')->lockForUpdate()->get();
            FbMarketplaceListing::where('property_id', 290)->orderBy('id')->lockForUpdate()->get();
            if ($existing = $this->receipt()) {
                if (!hash_equals($existing['fingerprint'] ?? '', $fingerprint)) {
                    $this->fail('Immutable exact290 receipt; cannot reset/retarget capacity.');
                }
                return $existing;
            }
            $preview = $this->preview($proof);
            if (!hash_equals($preview['fingerprint'], $fingerprint)) {
                $this->fail('Preview changed; reload. No partial writes.');
            }
            $receipt = [...$preview, 'applied_at' => now()->toIso8601String(), 'actor_id' => auth()->id()];
            RecurringIssueState::create(['key' => self::KEY, 'payload' => $receipt]);
            if ($this->hash($this->receipt() ?? []) !== $this->hash($receipt)) {
                $this->fail('Receipt readback failed; rollback.');
            }
            return $receipt;
        });
    }
    public function policy(int $propertyId): ?array
    {
        if ($propertyId !== 290 || !$receipt = $this->receipt()) {
            return null;
        }
        $unsigned = $receipt;
        unset($unsigned['fingerprint'], $unsigned['applied_at'], $unsigned['actor_id']);
        $valid = ($receipt['policy'] ?? null) === self::KEY && ($receipt['property_id'] ?? null) === 290 && ($receipt['authority'] ?? null) === self::AUTHORITY && ($receipt['active_target'] ?? null) === 3 && ($receipt['historical_ceiling'] ?? null) === 3 && $this->hash($receipt['pairs'] ?? []) === $this->hash(self::PAIRS) && $this->hash($receipt['deleted_items'] ?? []) === $this->hash(self::DELETED_ITEMS) && $this->hash($receipt['reconciled_reservations'] ?? []) === $this->hash(self::RESERVATIONS) && hash_equals($this->hash($unsigned), $receipt['fingerprint'] ?? '');
        try {
            $data = $this->inputs();
            $valid = $valid && hash_equals($receipt['assignments_hash'] ?? '', $this->hash($data['assignments']));
        } catch (ValidationException) {
            $valid = false;
        }
        return [...$receipt, 'valid' => $valid];
    }
    public function releasedItems(): array
    {
        $policy = $this->policy(290);
        return $policy['valid'] ?? false ? array_map(function (array $item): array {
            // Archive-only references have no invented native identity.
            return [...$item, 'listing_id' => empty($item['archive_only']) ? FbMarketplaceListing::where('item_id', $item['item_id'])->where('seller_id', $item['seller_id'])->where('property_id', 290)->value('id') : null];
        }, $policy['deleted_items']) : [];
    }
    private function url(string $id): string
    {
        return 'https://www.facebook.com/marketplace/item/' . $id . '/';
    }
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['celuk290' => $message]);
    }
}
