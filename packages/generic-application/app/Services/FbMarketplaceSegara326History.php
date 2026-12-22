<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
/** Two exact owner dispositions; no archive/native/Facebook mutation. */
class FbMarketplaceSegara326History
{
    use \App\RuntimeConfig\Generated\C_75585e7a0a892a91274c948c;
    public const RESERVATIONS = [self::PAK => ['account' => 'Premanandaa', 'date' => '2026-09-14', 'assigned_at' => '2026-09-14T13:54:07.991Z'], self::NI => ['account' => 'Devi Property Bali', 'date' => '2026-09-23', 'assigned_at' => '2026-09-22T19:40:32.674Z']];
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
        $property = Property::withTrashed()->find(326);
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->first();
        if (!$property || $property->trashed() || $property->status !== 'Published' || $property->hide_price || !$archive || !RecurringIssueState::where('key', FbMarketplaceWorkflow::IMPORT_KEY)->exists()) {
            $this->fail('Published visible-price source326 and imported archive required.');
        }
        $hashes = [];
        foreach (self::RESERVATIONS as $seller => $identity) {
            $rows = collect($archive->payload['assignments'] ?? [])->filter(fn($row) => is_array($row) && ($row['property_id'] ?? null) === 326 && ($row['account'] ?? null) === $identity['account'] && ($row['date'] ?? null) === $identity['date'] && ($row['assigned_at'] ?? null) === $identity['assigned_at'] && ($row['status'] ?? null) === 'assigned' && ($row['approval_status'] ?? null) === 'pending' && ($row['verified_at'] ?? null) === '2026-09-04T16:36:57+08:00' && blank($row['marketplace_url'] ?? null) && blank($row['url'] ?? null) && blank($row['published_at'] ?? null) && blank($row['approved_at'] ?? null) && blank($row['submission_attempted_at'] ?? null));
            if ($rows->count() !== 1) {
                $this->fail('Exact reservation missing, changed or ambiguous; preserve all other history.');
            }
            $hashes[(string) $seller] = $this->hash($rows->first());
        }
        $original = FbMarketplaceListing::where('item_id', self::ORIGINAL)->get();
        if ($original->contains(fn($row) => $row->property_id !== 326 || $row->seller_id !== self::PAK || $row->protected)) {
            $this->fail('Original item identity/protection conflict; do not release.');
        }
        return [$property, $archive, $hashes];
    }
    public function preview(): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        [$property, $archive, $hashes] = $this->context();
        $preview = ['policy' => self::KEY, 'property_id' => 326, 'authority' => self::AUTHORITY, 'reservation_hashes' => $hashes, 'pakyan_original_item' => self::ORIGINAL, 'pakyan_disposition' => 'owner_reported_deleted', 'ni_disposition' => 'owner_accepted_unresolved_history', 'historical_ceiling' => 3, 'active_target' => 3, 'source_hash' => $this->hash(app(FbMarketplaceWorkflow::class)->snapshot($property)), 'archive_hash' => $this->hash($archive->payload), 'native_hash' => $this->hash(FbMarketplaceListing::where('property_id', 326)->orWhere('item_id', self::ORIGINAL)->orderBy('id')->get()->map->toArray()->all()), 'native_changes' => 0, 'archive_changes' => 0, 'external_writes' => 0, 'approval_changes' => 0, 'facebook_deletion_verified' => false, 'alias_asserted' => false];
        $preview['fingerprint'] = $this->hash($preview);
        return $preview;
    }
    public function apply(string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return DB::transaction(function () use ($fingerprint) {
            Property::withTrashed()->lockForUpdate()->findOrFail(326);
            RecurringIssueState::whereIn('key', ['marketplace-properties', FbMarketplaceWorkflow::IMPORT_KEY, self::KEY])->orderBy('id')->lockForUpdate()->get();
            FbMarketplaceListing::where('property_id', 326)->orWhere('item_id', self::ORIGINAL)->orderBy('id')->lockForUpdate()->get();
            if ($existing = $this->receipt()) {
                if (!hash_equals($existing['fingerprint'] ?? '', $fingerprint)) {
                    $this->fail('Immutable receipt; never reset capacity.');
                }
                return $existing;
            }
            $preview = $this->preview();
            if (!hash_equals($preview['fingerprint'], $fingerprint)) {
                $this->fail('Preview changed; reload. No partial writes.');
            }
            $receipt = [...$preview, 'applied_at' => now()->toIso8601String(), 'actor_id' => auth()->id()];
            RecurringIssueState::create(['key' => self::KEY, 'payload' => $receipt]);
            if ($this->hash($this->receipt() ?? []) !== $this->hash($receipt)) {
                $this->fail('Persisted readback failed; rollback.');
            }
            return $receipt;
        });
    }
    public function policy(int $property): ?array
    {
        if ($property !== 326 || !$receipt = $this->receipt()) {
            return null;
        }
        $unsigned = $receipt;
        unset($unsigned['fingerprint'], $unsigned['actor_id'], $unsigned['applied_at']);
        $valid = ($receipt['policy'] ?? null) === self::KEY && ($receipt['property_id'] ?? null) === 326 && ($receipt['authority'] ?? null) === self::AUTHORITY && ($receipt['pakyan_original_item'] ?? null) === self::ORIGINAL && ($receipt['pakyan_disposition'] ?? null) === 'owner_reported_deleted' && ($receipt['ni_disposition'] ?? null) === 'owner_accepted_unresolved_history' && ($receipt['historical_ceiling'] ?? null) === 3 && ($receipt['active_target'] ?? null) === 3 && ($receipt['native_changes'] ?? null) === 0 && ($receipt['archive_changes'] ?? null) === 0 && ($receipt['external_writes'] ?? null) === 0 && ($receipt['approval_changes'] ?? null) === 0 && ($receipt['facebook_deletion_verified'] ?? null) === false && ($receipt['alias_asserted'] ?? null) === false && hash_equals($this->hash($unsigned), $receipt['fingerprint'] ?? '');
        try {
            [, , $hashes] = $this->context();
            $valid = $valid && hash_equals($this->hash($hashes), $this->hash($receipt['reservation_hashes'] ?? []));
        } catch (ValidationException) {
            $valid = false;
        }
        return [...$receipt, 'valid' => $valid];
    }
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['segara326' => $message]);
    }
}
