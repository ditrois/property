<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
/** One proven July reservation identity. Not a deletion, waiver, approval or extra slot. */
class FbMarketplaceMengwi279History
{
    use \App\RuntimeConfig\Generated\C_7961cac7e5232593b90e191f;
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
        $property = Property::withTrashed()->find(279);
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->first();
        $row = FbMarketplaceListing::where('item_id', self::ITEM)->first();
        if (!$property || $property->trashed() || $property->status !== 'Published' || $property->hide_price || !$archive || !RecurringIssueState::where('key', FbMarketplaceWorkflow::IMPORT_KEY)->exists()) {
            $this->fail('Perlu source279 Published dan cutover/archive lengkap.');
        }
        if (!$row || $row->property_id !== 279 || $row->seller_id !== self::SELLER || $row->url !== 'https://www.facebook.com/marketplace/item/' . self::ITEM . '/' || $row->protected || $row->status !== 'active' || !$row->approval_verified || !$row->observed_at || !$row->owner_verified_at || !$row->buyer_verified_at || $row->buyer_seller_id !== self::BUYER) {
            $this->fail('Perlu exact Ni279 item201331 active, unprotected, owner+Pakyan buyer verified.');
        }
        $matches = collect($archive->payload['assignments'] ?? [])->filter(fn($a) => is_array($a) && ($a['property_id'] ?? null) === 279 && ($a['account'] ?? null) === 'Devi Property Bali' && ($a['date'] ?? null) === '2026-07-26' && ($a['assigned_at'] ?? null) === '2026-07-26T12:40:00.000Z' && ($a['published_at'] ?? null) === '2026-07-26T13:16:00.000Z' && ($a['status'] ?? null) === 'published' && ($a['approval_status'] ?? null) === 'approved' && blank($a['marketplace_url'] ?? null) && blank($a['url'] ?? null));
        if ($matches->count() !== 1) {
            $this->fail('Exact July26 URL-less archive berubah/hilang/ambigu; reservasi lain tetap dihitung.');
        }
        $assignment = $matches->first();
        return compact('property', 'archive', 'row', 'assignment');
    }
    public function preview(array $proof): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        Validator::make($proof, ['owner_at' => 'required|date', 'buyer_at' => 'required|date'])->validate();
        $data = $this->inputs();
        $times = [];
        foreach (['owner_at', 'buyer_at'] as $field) {
            $at = CarbonImmutable::parse($proof[$field]);
            if ($at->isFuture() || $at->lt(now()->subDay()) || $at->lt($data['row']->observed_at)) {
                $this->fail('Fresh exact owner card26July + canonical buyer proof perlu sesudah observasi terakhir, dalam24jam.');
            }
            $times[$field] = $at->toIso8601String();
        }
        $preview = ['policy' => self::KEY, 'property_id' => 279, 'seller_id' => self::SELLER, 'canonical_item' => self::ITEM, 'archive_date' => '2026-07-26', 'proof' => $times, 'historical_ceiling' => 3, 'active_target' => 3, 'source_hash' => $this->hash(app(FbMarketplaceWorkflow::class)->snapshot($data['property'])), 'archive_hash' => $this->hash($data['archive']->payload), 'assignment_hash' => $this->hash($data['assignment']), 'canonical_hash' => $this->hash($data['row']->toArray()), 'external_writes' => 0, 'native_changes' => 0, 'approval_changes' => 0, 'archive_changes' => 0];
        $preview['fingerprint'] = $this->hash($preview);
        return $preview;
    }
    public function apply(array $proof, string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return DB::transaction(function () use ($proof, $fingerprint) {
            Property::withTrashed()->lockForUpdate()->findOrFail(279);
            RecurringIssueState::whereIn('key', ['marketplace-properties', FbMarketplaceWorkflow::IMPORT_KEY])->orderBy('key')->lockForUpdate()->get();
            FbMarketplaceListing::where('property_id', 279)->orderBy('id')->lockForUpdate()->get();
            if ($receipt = $this->receipt()) {
                if (!hash_equals($receipt['fingerprint'] ?? '', $fingerprint)) {
                    $this->fail('Receipt immutable; tidak mereset atau retarget slot.');
                }
                return $receipt;
            }
            $preview = $this->preview($proof);
            if (!hash_equals($preview['fingerprint'], $fingerprint)) {
                $this->fail('Preview berubah; periksa ulang sebelum konfirmasi.');
            }
            $receipt = [...$preview, 'applied_at' => now()->toIso8601String(), 'actor_id' => auth()->id()];
            RecurringIssueState::create(['key' => self::KEY, 'payload' => $receipt]);
            if ($this->hash($this->receipt() ?? []) !== $this->hash($receipt)) {
                $this->fail('Receipt readback gagal; rollback.');
            }
            return $this->receipt();
        });
    }
    public function policy(int $propertyId): ?array
    {
        if ($propertyId !== 279 || !$receipt = $this->receipt()) {
            return null;
        }
        $unsigned = $receipt;
        unset($unsigned['fingerprint'], $unsigned['applied_at'], $unsigned['actor_id']);
        $valid = ($receipt['policy'] ?? null) === self::KEY && ($receipt['property_id'] ?? null) === 279 && ($receipt['seller_id'] ?? null) === self::SELLER && ($receipt['canonical_item'] ?? null) === self::ITEM && ($receipt['archive_date'] ?? null) === '2026-07-26' && ($receipt['historical_ceiling'] ?? null) === 3 && ($receipt['active_target'] ?? null) === 3 && hash_equals($this->hash($unsigned), $receipt['fingerprint'] ?? '');
        try {
            $data = $this->inputs();
            $valid = $valid && hash_equals($receipt['assignment_hash'] ?? '', $this->hash($data['assignment']));
        } catch (ValidationException $e) {
            $valid = false;
        }
        return [...$receipt, 'valid' => $valid];
    }
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['mengwi279' => $message]);
    }
}
