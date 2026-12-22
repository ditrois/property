<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
/** Exact owner exception, not deletion, approval, a generic alias merger or skip revocation. */
class FbMarketplaceNiWayan275Continuation
{
    use \App\RuntimeConfig\Generated\C_f37ab36d51d1e536f74b52d2;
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
        $property = Property::withTrashed()->find(275);
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->first();
        if (!$property || $property->trashed() || $property->status !== 'Published' || $property->hide_price || !$archive || !RecurringIssueState::where('key', FbMarketplaceWorkflow::IMPORT_KEY)->exists()) {
            $this->fail('Perlu source Published dan cutover/archive lengkap.');
        }
        $skip = FbMarketplaceListing::where('item_id', self::SKIP)->first();
        if (!$skip || $skip->property_id !== 275 || $skip->seller_id !== self::SELLER || !$skip->protected) {
            $this->fail('Exact permanent skip harus tetap terproteksi; jangan menebak atau melepasnya.');
        }
        $rows = $archiveRows = [];
        foreach (self::PAIRS as $key => $pair) {
            $row = FbMarketplaceListing::where('item_id', $pair['canonical_item'])->first();
            if (!$row || $row->property_id !== 275 || $row->seller_id !== self::SELLER || $row->url !== $this->url($pair['canonical_item']) || $row->protected || $row->status !== 'active' || !$row->approval_verified || !$row->observed_at || !$row->owner_verified_at || !$row->buyer_verified_at || $row->buyer_seller_id !== self::BUYER || FbMarketplaceListing::where('item_id', $pair['archive_item'] ?? $pair['recovered_item'])->exists()) {
                $this->fail('Perlu exact existing Ni275 active owner/buyer verified tanpa native alias conflict atau protection.');
            }
            $matches = collect($archive->payload['assignments'] ?? [])->filter(function ($a) use ($pair) {
                return is_array($a) && ($a['property_id'] ?? null) === 275 && ($a['account'] ?? null) === 'Devi Property Bali' && ($a['date'] ?? null) === $pair['date'] && ($a['status'] ?? null) === 'published' && ($a['approval_status'] ?? null) === 'approved' && (isset($pair['archive_item']) ? ($a['marketplace_url'] ?? null) === $this->url($pair['archive_item']) : blank($a['marketplace_url'] ?? null) && blank($a['url'] ?? null));
            });
            if ($matches->count() !== 1) {
                $this->fail('Exact original July/August assignment berubah/hilang/ambigu; tidak melepas reservasi lain.');
            }
            $rows[$key] = $row;
            $archiveRows[$key] = $matches->first();
        }
        return compact('property', 'archive', 'skip', 'rows', 'archiveRows');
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
                    $this->fail('Fresh owner Edit/product dan independent buyer checks harus sesudah observasi terakhir, dalam24jam.');
                }
                $times[$field] = $at->toIso8601String();
            }
        }
        $preview = ['policy' => self::KEY, 'property_id' => 275, 'seller_id' => self::SELLER, 'buyer_seller_id' => self::BUYER, 'pairs' => self::PAIRS, 'extra_historical_slots' => 1, 'historical_ceiling' => 4, 'active_target' => 3, 'protected_item' => self::SKIP, 'authority' => \App\Support\RuntimePolicy::text('extension.texts.T_886e8f8defbb00d401e45916'), 'august_original_issue' => \App\Support\RuntimePolicy::text('extension.texts.T_62bdcb37a17285c8b89845fc'), 'proof' => $times, 'source_hash' => $this->hash(app(FbMarketplaceWorkflow::class)->snapshot($data['property'])), 'archive_hash' => $this->hash($data['archive']->payload), 'archive_rows_hash' => $this->hash($data['archiveRows']), 'skip_hash' => $this->hash($data['skip']->toArray()), 'canonical_hashes' => array_map(fn($r) => $this->hash($r->toArray()), $data['rows']), 'external_writes' => 0, 'native_changes' => 0, 'approval_changes' => 0, 'archive_changes' => 0];
        $preview['fingerprint'] = $this->hash($preview);
        return $preview;
    }
    public function apply(array $proof, string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return DB::transaction(function () use ($proof, $fingerprint) {
            Property::withTrashed()->lockForUpdate()->findOrFail(275);
            RecurringIssueState::where('key', 'marketplace-properties')->lockForUpdate()->firstOrFail();
            FbMarketplaceListing::where('property_id', 275)->orderBy('id')->lockForUpdate()->get();
            if ($existing = $this->receipt()) {
                if (!hash_equals($existing['fingerprint'] ?? '', $fingerprint)) {
                    $this->fail('Receipt immutable; tidak mereset slot atau mengganti keputusan.');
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
    /** Read-only and fail-closed. Positive refreshes do not erase proven identities. */
    public function policy(int $propertyId): ?array
    {
        if ($propertyId !== 275 || !$receipt = $this->receipt()) {
            return null;
        }
        $unsigned = $receipt;
        unset($unsigned['fingerprint'], $unsigned['applied_at'], $unsigned['actor_id']);
        $valid = ($receipt['policy'] ?? null) === self::KEY && ($receipt['property_id'] ?? null) === 275 && ($receipt['seller_id'] ?? null) === self::SELLER && ($receipt['buyer_seller_id'] ?? null) === self::BUYER && $this->hash($receipt['pairs'] ?? []) === $this->hash(self::PAIRS) && ($receipt['extra_historical_slots'] ?? null) === 1 && ($receipt['historical_ceiling'] ?? null) === 4 && ($receipt['active_target'] ?? null) === 3 && ($receipt['protected_item'] ?? null) === self::SKIP && hash_equals($this->hash($unsigned), $receipt['fingerprint'] ?? '');
        try {
            $data = $this->inputs();
            $valid = $valid && hash_equals($receipt['archive_rows_hash'] ?? '', $this->hash($data['archiveRows'])) && hash_equals($receipt['skip_hash'] ?? '', $this->hash($data['skip']->toArray()));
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
        throw ValidationException::withMessages(['ni275Continuation' => $message]);
    }
}
