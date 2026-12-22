<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
/** Proven same-offer identities, not a waiver, deletion, approval or extra slot. */
class FbMarketplaceBeng278History
{
    use \App\RuntimeConfig\Generated\C_1da88247a9be8d35bc6143c4;
    private function hash(array $data): string
    {
        return app(FbMarketplaceHistoricalBaselines::class)->hash($data);
    }
    public function receipt(): ?array
    {
        return RecurringIssueState::where('key', self::KEY)->first()?->payload;
    }
    private function inputs(): array
    {
        $property = Property::withTrashed()->find(278);
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->first();
        if (!$property || $property->trashed() || $property->status !== 'Published' || $property->hide_price || !$archive || !RecurringIssueState::where('key', FbMarketplaceWorkflow::IMPORT_KEY)->exists()) {
            $this->fail('Perlu source278 Published dan cutover/archive lengkap.');
        }
        $rows = $archiveRows = [];
        foreach (self::PAIRS as $key => $pair) {
            $row = FbMarketplaceListing::where('item_id', $pair['canonical_item'])->first();
            if (!$row || $row->property_id !== 278 || $row->seller_id !== $pair['seller'] || $row->url !== $this->url($pair['canonical_item']) || $row->protected || $row->status !== 'active' || !$row->approval_verified || !$row->observed_at || !$row->owner_verified_at || !$row->buyer_verified_at || $row->buyer_seller_id !== $pair['buyer'] || isset($pair['archive_item']) && FbMarketplaceListing::where('item_id', $pair['archive_item'])->exists()) {
                $this->fail('Perlu exact canonical278 active owner+buyer verified tanpa proteksi/native alias conflict.');
            }
            $matches = collect($archive->payload['assignments'] ?? [])->filter(function ($a) use ($pair) {
                return is_array($a) && ($a['property_id'] ?? null) === 278 && ($a['account'] ?? null) === $pair['account'] && ($a['date'] ?? null) === $pair['date'] && ($a['status'] ?? null) === 'published' && ($a['approval_status'] ?? null) === 'approved' && (isset($pair['archive_item']) ? ($a['marketplace_url'] ?? null) === $this->url($pair['archive_item']) : ($a['assigned_at'] ?? null) === $pair['assigned_at'] && blank($a['marketplace_url'] ?? null) && blank($a['url'] ?? null));
            });
            if ($matches->count() !== 1) {
                $this->fail('Exact original278 assignment berubah/hilang/ambigu; reservasi lain tetap dihitung.');
            }
            $rows[$key] = $row;
            $archiveRows[$key] = $matches->first();
        }
        return compact('property', 'archive', 'rows', 'archiveRows');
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
                    $this->fail('Fresh original-owner Edit/product dan independent canonical-buyer proof harus sesudah observasi terakhir, dalam24jam.');
                }
                $times[$field] = $at->toIso8601String();
            }
        }
        $preview = ['policy' => self::KEY, 'property_id' => 278, 'pairs' => self::PAIRS, 'proof' => $times, 'historical_ceiling' => 3, 'active_target' => 3, 'source_hash' => $this->hash(app(FbMarketplaceWorkflow::class)->snapshot($data['property'])), 'archive_hash' => $this->hash($data['archive']->payload), 'archive_rows_hash' => $this->hash($data['archiveRows']), 'canonical_hashes' => array_map(fn($r) => $this->hash($r->toArray()), $data['rows']), 'external_writes' => 0, 'native_changes' => 0, 'approval_changes' => 0, 'archive_changes' => 0];
        $preview['fingerprint'] = $this->hash($preview);
        return $preview;
    }
    public function apply(array $proof, string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return DB::transaction(function () use ($proof, $fingerprint) {
            Property::withTrashed()->lockForUpdate()->findOrFail(278);
            RecurringIssueState::where('key', 'marketplace-properties')->lockForUpdate()->firstOrFail();
            FbMarketplaceListing::where('property_id', 278)->orderBy('id')->lockForUpdate()->get();
            if ($existing = $this->receipt()) {
                if (!hash_equals($existing['fingerprint'] ?? '', $fingerprint)) {
                    $this->fail('Receipt immutable; tidak mereset atau retarget slot.');
                }
                return $existing;
            }
            $preview = $this->preview($proof);
            if (!hash_equals($preview['fingerprint'], $fingerprint)) {
                $this->fail('Preview berubah; periksa ulang sebelum konfirmasi.');
            }
            RecurringIssueState::create(['key' => self::KEY, 'payload' => [...$preview, 'applied_at' => now()->toIso8601String(), 'actor_id' => auth()->id()]]);
            return $this->receipt();
        });
    }
    /** Positive refreshes keep identity; later conflicting status/mapping fails closed. */
    public function policy(int $propertyId): ?array
    {
        if ($propertyId !== 278 || !$receipt = $this->receipt()) {
            return null;
        }
        $unsigned = $receipt;
        unset($unsigned['fingerprint'], $unsigned['applied_at'], $unsigned['actor_id']);
        $valid = ($receipt['policy'] ?? null) === self::KEY && ($receipt['property_id'] ?? null) === 278 && $this->hash($receipt['pairs'] ?? []) === $this->hash(self::PAIRS) && ($receipt['historical_ceiling'] ?? null) === 3 && ($receipt['active_target'] ?? null) === 3 && hash_equals($this->hash($unsigned), $receipt['fingerprint'] ?? '');
        try {
            $data = $this->inputs();
            $valid = $valid && hash_equals($receipt['archive_rows_hash'] ?? '', $this->hash($data['archiveRows']));
        } catch (ValidationException $e) {
            $valid = false;
        }
        return [...$receipt, 'valid' => $valid];
    }
    private function url(string $item): string
    {
        return 'https://www.facebook.com/marketplace/item/' . $item . '/';
    }
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['beng278' => $message]);
    }
}
