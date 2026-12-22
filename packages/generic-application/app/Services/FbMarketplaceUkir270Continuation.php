<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
/** One owner-accepted unresolved reservation, not an inferred deletion or alias. */
class FbMarketplaceUkir270Continuation
{
    use \App\RuntimeConfig\Generated\C_13254ba9a81e4479ddec3429;
    public function receipt(): ?array
    {
        return RecurringIssueState::where('key', self::KEY)->first()?->payload;
    }
    private function hash(array $value): string
    {
        return app(FbMarketplaceHistoricalBaselines::class)->hash($value);
    }
    private function context(): array
    {
        $property = Property::withTrashed()->find(270);
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->first();
        if (!$property || $property->trashed() || $property->status !== 'Published' || $property->hide_price || !$archive || !RecurringIssueState::where('key', FbMarketplaceWorkflow::IMPORT_KEY)->exists()) {
            $this->fail('Published visible-price Property270 and imported archive required.');
        }
        $rows = collect($archive->payload['assignments'] ?? [])->filter(fn($a) => is_array($a) && ($a['property_id'] ?? null) === 270 && ($a['account'] ?? null) === 'Devi Property Bali' && ($a['date'] ?? null) === '2026-08-14' && ($a['status'] ?? null) === 'published' && ($a['approval_status'] ?? null) === 'approved' && ($a['assigned_at'] ?? null) === '2026-08-13T23:39:12.131Z' && ($a['published_at'] ?? null) === '2026-08-14T13:44:04.000Z' && ($a['marketplace_url_status'] ?? null) === 'published_verified_in_seller_inventory_url_not_captured' && blank($a['marketplace_url'] ?? null) && blank($a['url'] ?? null));
        if ($rows->count() !== 1) {
            $this->fail('Exact14August reservation missing, changed or ambiguous; preserve all others.');
        }
        $skip = FbMarketplaceListing::where('item_id', self::SKIP)->first();
        if (!$skip || $skip->property_id !== 270 || $skip->seller_id !== self::SELLER || !$skip->protected) {
            $this->fail('Exact permanent skip must remain protected and untouched.');
        }
        return [$property, $archive, $this->hash($rows->first()), $this->hash($skip->toArray())];
    }
    public function preview(): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        [$property, $archive, $reservationHash, $skipHash] = $this->context();
        $preview = ['policy' => self::KEY, 'property_id' => 270, 'seller_id' => self::SELLER, 'authority' => self::AUTHORITY, 'waived_reservation_count' => 1, 'waived_reservation_hash' => $reservationHash, 'active_target' => 3, 'historical_ceiling' => 4, 'extra_historical_slots' => 1, 'protected_item' => self::SKIP, 'skip_hash' => $skipHash, 'disposition' => 'owner_accepted_unresolved_history', 'source_hash' => $this->hash(app(FbMarketplaceWorkflow::class)->snapshot($property)), 'archive_hash' => $this->hash($archive->payload), 'native_hash' => $this->hash(FbMarketplaceListing::where('property_id', 270)->orderBy('id')->get()->map->toArray()->all()), 'native_changes' => 0, 'archive_changes' => 0, 'external_writes' => 0, 'facebook_deletion_verified' => false, 'approval_changes' => 0];
        $preview['fingerprint'] = $this->hash($preview);
        return $preview;
    }
    public function apply(string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return DB::transaction(function () use ($fingerprint) {
            Property::withTrashed()->lockForUpdate()->findOrFail(270);
            RecurringIssueState::whereIn('key', ['marketplace-properties', FbMarketplaceWorkflow::IMPORT_KEY, self::KEY])->orderBy('id')->lockForUpdate()->get();
            FbMarketplaceListing::where('property_id', 270)->orderBy('id')->lockForUpdate()->get();
            if ($existing = $this->receipt()) {
                if (!hash_equals($existing['fingerprint'] ?? '', $fingerprint)) {
                    $this->fail('Immutable receipt; never reset posting capacity.');
                }
                return $existing;
            }
            $preview = $this->preview();
            if (!hash_equals($preview['fingerprint'], $fingerprint)) {
                $this->fail('Preview changed; reload before applying. No partial writes.');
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
        if ($property !== 270 || !$receipt = $this->receipt()) {
            return null;
        }
        $unsigned = $receipt;
        unset($unsigned['fingerprint'], $unsigned['applied_at'], $unsigned['actor_id']);
        $valid = ($receipt['policy'] ?? null) === self::KEY && ($receipt['property_id'] ?? null) === 270 && ($receipt['seller_id'] ?? null) === self::SELLER && ($receipt['authority'] ?? null) === self::AUTHORITY && ($receipt['disposition'] ?? null) === 'owner_accepted_unresolved_history' && ($receipt['waived_reservation_count'] ?? null) === 1 && ($receipt['historical_ceiling'] ?? null) === 4 && ($receipt['extra_historical_slots'] ?? null) === 1 && ($receipt['protected_item'] ?? null) === self::SKIP && ($receipt['active_target'] ?? null) === 3 && ($receipt['native_changes'] ?? null) === 0 && ($receipt['archive_changes'] ?? null) === 0 && ($receipt['external_writes'] ?? null) === 0 && ($receipt['approval_changes'] ?? null) === 0 && ($receipt['facebook_deletion_verified'] ?? null) === false && hash_equals($this->hash($unsigned), $receipt['fingerprint'] ?? '');
        try {
            [, , $reservationHash, $skipHash] = $this->context();
            $valid = $valid && hash_equals($receipt['waived_reservation_hash'] ?? '', $reservationHash) && hash_equals($receipt['skip_hash'] ?? '', $skipHash);
        } catch (ValidationException) {
            $valid = false;
        }
        return [...$receipt, 'valid' => $valid];
    }
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['ukir270' => $message]);
    }
}
