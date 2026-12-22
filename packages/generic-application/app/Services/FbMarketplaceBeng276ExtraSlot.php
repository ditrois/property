<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
/** One exact owner exception; does not inspect or modify Facebook's skipped offer. */
class FbMarketplaceBeng276ExtraSlot
{
    use \App\RuntimeConfig\Generated\C_23e0cda18e1efef08a6ce1b9;
    private function hash(array $data): string
    {
        return app(FbMarketplaceHistoricalBaselines::class)->hash($data);
    }
    public function receipt(): ?array
    {
        return RecurringIssueState::where('key', self::KEY)->first()?->payload;
    }
    private function context(): array
    {
        $property = Property::withTrashed()->find(276);
        $skip = FbMarketplaceListing::where('item_id', self::SKIP)->first();
        $alias = app(FbMarketplaceBeng276NiAlias::class)->link(276);
        if (!$property || $property->trashed() || $property->status !== 'Published' || $property->hide_price || !RecurringIssueState::where('key', FbMarketplaceWorkflow::IMPORT_KEY)->exists() || !$skip || $skip->property_id !== 276 || $skip->seller_id !== self::SELLER || !$skip->protected || !($alias['valid'] ?? false)) {
            $this->fail('Published276, cutover, valid exact Ni alias and preserved permanent skip required.');
        }
        return ['source_hash' => $this->hash(app(FbMarketplaceWorkflow::class)->snapshot($property)), 'skip_hash' => $this->hash($skip->toArray()), 'alias_hash' => $this->hash($alias), 'archive_hash' => $this->hash(RecurringIssueState::where('key', 'marketplace-properties')->firstOrFail()->payload), 'native_hash' => $this->hash(FbMarketplaceListing::where('property_id', 276)->orderBy('id')->get()->map->toArray()->all())];
    }
    public function preview(): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        $preview = ['policy' => self::KEY, 'property_id' => 276, 'seller_id' => self::SELLER, 'authority' => self::AUTHORITY, 'protected_item' => self::SKIP, 'historical_ceiling' => 4, 'extra_historical_slots' => 1, 'active_target' => 3, ...$this->context(), 'external_writes' => 0, 'native_changes' => 0, 'archive_changes' => 0, 'approval_changes' => 0];
        $preview['fingerprint'] = $this->hash($preview);
        return $preview;
    }
    public function apply(string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return DB::transaction(function () use ($fingerprint) {
            Property::withTrashed()->lockForUpdate()->findOrFail(276);
            RecurringIssueState::whereIn('key', ['marketplace-properties', FbMarketplaceWorkflow::IMPORT_KEY, FbMarketplaceBeng276NiAlias::KEY, self::KEY])->orderBy('id')->lockForUpdate()->get();
            FbMarketplaceListing::where('property_id', 276)->orderBy('id')->lockForUpdate()->get();
            if ($existing = $this->receipt()) {
                if (!hash_equals($existing['fingerprint'] ?? '', $fingerprint)) {
                    $this->fail('Immutable receipt; no reset or retarget.');
                }
                return $existing;
            }
            $preview = $this->preview();
            if (!hash_equals($preview['fingerprint'], $fingerprint)) {
                $this->fail('Preview changed; reload before confirming.');
            }
            RecurringIssueState::create(['key' => self::KEY, 'payload' => [...$preview, 'applied_at' => now()->toIso8601String(), 'actor_id' => auth()->id()]]);
            return $this->receipt();
        });
    }
    public function policy(int $property): ?array
    {
        if ($property !== 276 || !$receipt = $this->receipt()) {
            return null;
        }
        $unsigned = $receipt;
        unset($unsigned['fingerprint'], $unsigned['applied_at'], $unsigned['actor_id']);
        $valid = ($receipt['policy'] ?? null) === self::KEY && ($receipt['property_id'] ?? null) === 276 && ($receipt['seller_id'] ?? null) === self::SELLER && ($receipt['protected_item'] ?? null) === self::SKIP && ($receipt['authority'] ?? null) === self::AUTHORITY && ($receipt['historical_ceiling'] ?? null) === 4 && ($receipt['extra_historical_slots'] ?? null) === 1 && ($receipt['active_target'] ?? null) === 3 && hash_equals($this->hash($unsigned), $receipt['fingerprint'] ?? '');
        try {
            $current = $this->context();
            foreach (['source_hash', 'skip_hash', 'alias_hash'] as $key) {
                $valid = $valid && hash_equals($receipt[$key] ?? '', $current[$key]);
            }
        } catch (ValidationException) {
            $valid = false;
        }
        return [...$receipt, 'valid' => $valid];
    }
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['beng276' => $message]);
    }
}
