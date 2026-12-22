<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
/** Later exact owner decision, without rewriting the earlier two-slot receipt. */
class FbMarketplaceNiWayan342ExtraSlot
{
    use \App\RuntimeConfig\Generated\C_beab7e73513f64002e6f9d84;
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
        $property = Property::withTrashed()->find(342);
        $deletion = app(FbMarketplaceNiWayan342Deletion::class);
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->first();
        $c = collect($archive?->payload['assignments'] ?? [])->filter(fn($a) => ($a['property_id'] ?? null) === 342 && ($a['account'] ?? null) === 'Devi Property Bali' && ($a['marketplace_url'] ?? null) === \App\Support\RuntimePolicy::text('extension.texts.T_af698e1c443c03fd21e1fb35'));
        if (!$property || $property->trashed() || $property->status !== 'Published' || $property->hide_price || !RecurringIssueState::where('key', FbMarketplaceWorkflow::IMPORT_KEY)->exists() || !$deletion->permitsPreservedRejection(self::SELLER, 342, \App\Support\RuntimePolicy::text('extension.texts.T_8d6f120ef22ade48341dd435'), 'rejected') || $c->count() !== 1 || ($c->first()['approval_status'] ?? null) !== 'rejected' || ($c->first()['accepted_existing_offer_resolution']['disposition'] ?? null) !== 'accepted_existing_offer_by_user') {
            $this->fail('Perlu source Published, receipt A/B exact sah dan rejected C/waiver asli tetap.');
        }
        $snapshot = app(FbMarketplaceWorkflow::class)->snapshot($property);
        $anchors = FbMarketplaceListing::whereIn('item_id', self::ANCHORS)->orderBy('item_id')->get();
        if ($anchors->count() !== 2 || $anchors->contains(fn($row) => $row->property_id !== 342 || $row->seller_id !== self::SELLER || $row->url !== 'https://www.facebook.com/marketplace/item/' . $row->item_id . '/' || $row->protected || $row->status !== 'active' || !$row->approval_verified || !$row->baseline_verified || $this->hash($row->source_snapshot ?? []) !== $this->hash($snapshot) || $row->buyer_seller_id !== \App\Support\RuntimePolicy::text('extension.texts.T_3401577f4ecddbc948cc4286') || !$row->owner_verified_at || !$row->buyer_verified_at || $row->owner_verified_at->isFuture() || $row->buyer_verified_at->isFuture() || $row->owner_verified_at->lt(now()->subDay()) || $row->buyer_verified_at->lt(now()->subDay()))) {
            $this->fail('Dua exact existing harus tetap active owner+buyer verified/current baseline, tanpa protection.');
        }
        return ['source_hash' => $this->hash($snapshot), 'preserved_c_hash' => $this->hash($c->first()), 'deletion_receipt_hash' => $this->hash($deletion->receipt()), 'anchor_rows_hash' => $this->hash($anchors->map->toArray()->all()), 'all_native_hash' => $this->hash(FbMarketplaceListing::where('property_id', 342)->orderBy('id')->get()->map->toArray()->all()), 'archive_hash' => $this->hash($archive->payload)];
    }
    public function preview(): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        $preview = ['policy' => self::KEY, 'property_id' => 342, 'seller_id' => self::SELLER, 'anchors' => self::ANCHORS, 'preserved_rejected_c' => \App\Support\RuntimePolicy::text('extension.texts.T_8d6f120ef22ade48341dd435'), 'extra_historical_slots' => 1, 'historical_ceiling' => 4, 'active_target' => 3, 'authority' => \App\Support\RuntimePolicy::text('extension.texts.T_79486e7ce1844dd037831f2f'), ...$this->inputs(), 'external_writes' => 0, 'native_changes' => 0, 'archive_changes' => 0, 'approval_changes' => 0];
        $preview['fingerprint'] = $this->hash($preview);
        return $preview;
    }
    public function apply(string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return DB::transaction(function () use ($fingerprint) {
            Property::withTrashed()->lockForUpdate()->findOrFail(342);
            RecurringIssueState::whereIn('key', ['marketplace-properties', FbMarketplaceWorkflow::IMPORT_KEY, FbMarketplaceNiWayan342Deletion::KEY])->orderBy('id')->lockForUpdate()->get();
            FbMarketplaceListing::where('property_id', 342)->orderBy('id')->lockForUpdate()->get();
            if ($receipt = $this->receipt()) {
                if (!hash_equals($receipt['fingerprint'] ?? '', $fingerprint)) {
                    $this->fail('Receipt immutable; tidak mengulang/reset slot.');
                }
                return $receipt;
            }
            $preview = $this->preview();
            if (!hash_equals($preview['fingerprint'], $fingerprint)) {
                $this->fail('Preview berubah; tidak ada perubahan data.');
            }
            $receipt = [...$preview, 'actor_id' => auth()->id(), 'applied_at' => now()->toIso8601String()];
            RecurringIssueState::create(['key' => self::KEY, 'payload' => $receipt]);
            if (!hash_equals($this->hash($receipt), $this->hash($this->receipt() ?? []))) {
                $this->fail('Receipt readback gagal; rollback.');
            }
            return $receipt;
        });
    }
    public function policy(int $property): ?array
    {
        if ($property !== 342 || !$receipt = $this->receipt()) {
            return null;
        }
        $unsigned = $receipt;
        unset($unsigned['fingerprint'], $unsigned['actor_id'], $unsigned['applied_at']);
        $valid = ($receipt['policy'] ?? null) === self::KEY && ($receipt['seller_id'] ?? null) === self::SELLER && ($receipt['property_id'] ?? null) === 342 && ($receipt['anchors'] ?? null) === self::ANCHORS && ($receipt['preserved_rejected_c'] ?? null) === \App\Support\RuntimePolicy::text('extension.texts.T_8d6f120ef22ade48341dd435') && ($receipt['extra_historical_slots'] ?? null) === 1 && ($receipt['historical_ceiling'] ?? null) === 4 && ($receipt['active_target'] ?? null) === 3 && hash_equals($this->hash($unsigned), $receipt['fingerprint'] ?? '');
        try {
            $current = $this->inputs();
            foreach (['source_hash', 'preserved_c_hash', 'deletion_receipt_hash'] as $field) {
                $valid = $valid && hash_equals($receipt[$field] ?? '', $current[$field]);
            }
        } catch (ValidationException $e) {
            $valid = false;
        }
        return [...$receipt, 'valid' => $valid];
    }
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['ni342Extra' => $message]);
    }
}
