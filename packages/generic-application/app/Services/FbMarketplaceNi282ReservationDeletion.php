<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
/** One owner-reported deleted URL-less submission; never invent a native item. */
class FbMarketplaceNi282ReservationDeletion
{
    use \App\RuntimeConfig\Generated\C_8aab24d22c6be2439b1be670;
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
        $property = Property::withTrashed()->find(282);
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->first();
        if (!$property || $property->trashed() || $property->status !== 'Published' || $property->hide_price || !$archive || !RecurringIssueState::where('key', FbMarketplaceWorkflow::IMPORT_KEY)->exists()) {
            $this->fail('Published visible-price Property282 and imported archive required.');
        }
        $matches = collect($archive->payload['assignments'] ?? [])->filter(fn($a) => is_array($a) && ($a['property_id'] ?? null) === 282 && ($a['account'] ?? null) === 'Devi Property Bali' && ($a['date'] ?? null) === '2026-08-14' && ($a['status'] ?? null) === 'published' && ($a['approval_status'] ?? null) === 'approved' && ($a['assigned_at'] ?? null) === '2026-08-13T23:39:12.131Z' && ($a['published_at'] ?? null) === '2026-08-14T13:44:04.000Z' && ($a['inventory_verified_at'] ?? null) === '2026-08-14T13:44:04.000Z' && ($a['approved_at'] ?? null) === '2026-08-15T12:35:32.917Z' && ($a['approval_verified_at'] ?? null) === '2026-08-15T12:35:32.917Z' && blank($a['marketplace_url'] ?? null) && blank($a['url'] ?? null));
        if ($matches->count() !== 1) {
            $this->fail('Exact 14 August reservation missing, changed or ambiguous; preserve all capacity.');
        }
        return [$property, $archive, $this->hash($matches->first())];
    }
    public function preview(): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        [$property, $archive, $assignmentHash] = $this->context();
        $preview = ['policy' => self::KEY, 'property_id' => 282, 'seller_id' => self::SELLER, 'authority' => self::AUTHORITY, 'disposition' => 'owner_reported_deleted_url_less_submission', 'released_reservation_count' => 1, 'assignment_hash' => $assignmentHash, 'active_target' => 3, 'historical_ceiling' => 3, 'source_hash' => $this->hash(app(FbMarketplaceWorkflow::class)->snapshot($property)), 'archive_hash' => $this->hash($archive->payload), 'native_hash' => $this->hash(FbMarketplaceListing::where('property_id', 282)->orderBy('id')->get()->map->toArray()->all()), 'native_changes' => 0, 'archive_changes' => 0, 'external_writes' => 0, 'approval_changes' => 0, 'facebook_deletion_verified' => false];
        $preview['fingerprint'] = $this->hash($preview);
        return $preview;
    }
    public function apply(string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        return DB::transaction(function () use ($fingerprint) {
            Property::withTrashed()->lockForUpdate()->findOrFail(282);
            RecurringIssueState::whereIn('key', ['marketplace-properties', FbMarketplaceWorkflow::IMPORT_KEY, self::KEY])->orderBy('id')->lockForUpdate()->get();
            FbMarketplaceListing::where('property_id', 282)->orderBy('id')->lockForUpdate()->get();
            if ($existing = $this->receipt()) {
                if (!hash_equals($existing['fingerprint'] ?? '', $fingerprint)) {
                    $this->fail('Immutable receipt; never reset or retarget capacity.');
                }
                return $existing;
            }
            $preview = $this->preview();
            if (!hash_equals($preview['fingerprint'], $fingerprint)) {
                $this->fail('Preview changed; reload before confirmation. No partial writes.');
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
        if ($propertyId !== 282 || !$receipt = $this->receipt()) {
            return null;
        }
        $unsigned = $receipt;
        unset($unsigned['fingerprint'], $unsigned['applied_at'], $unsigned['actor_id']);
        $valid = ($receipt['policy'] ?? null) === self::KEY && ($receipt['property_id'] ?? null) === 282 && ($receipt['seller_id'] ?? null) === self::SELLER && ($receipt['authority'] ?? null) === self::AUTHORITY && ($receipt['disposition'] ?? null) === 'owner_reported_deleted_url_less_submission' && ($receipt['released_reservation_count'] ?? null) === 1 && ($receipt['historical_ceiling'] ?? null) === 3 && ($receipt['active_target'] ?? null) === 3 && hash_equals($this->hash($unsigned), $receipt['fingerprint'] ?? '');
        try {
            [, , $assignmentHash] = $this->context();
            $valid = $valid && hash_equals($receipt['assignment_hash'] ?? '', $assignmentHash);
        } catch (ValidationException) {
            $valid = false;
        }
        return [...$receipt, 'valid' => $valid];
    }
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['ni282Reservation' => $message]);
    }
}
