<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
/** One independently observed archival URL -> exact owner Edit/product ID.
 * Not a generic merge, deletion disposition, approval or reservation release. */
class FbMarketplaceLegacyAlias275
{
    use \App\RuntimeConfig\Generated\C_2f4e04d164a62d1c28f2f704;
    /** Original v1 signing order. MySQL JSON storage may reorder object keys.
     * Reconstruct those bytes without changing the immutable stored receipt. */
    private const SIGNED_FIELDS = ['policy', 'pair', 'pair_sha256', 'archive_row_sha256', 'archive_payload_sha256', 'canonical_id', 'canonical_version', 'canonical_sha256', 'owner_at', 'buyer_at', 'evidence', 'external_writes', 'approval_changes', 'archive_changes'];
    /** Only independently verified, code-reviewed exact pairs; never caller IDs. */
    public static function forProperty(int $propertyId): ?self
    {
        return match ($propertyId) {
            254 => app(FbMarketplaceLegacyAlias254::class),
            275 => app(self::class),
            276 => app(FbMarketplaceBeng276Alias::class),
            282 => app(FbMarketplaceLegacyAlias282::class),
            default => null,
        };
    }
    private function digest(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
    }
    private function archiveRow(array $payload): array
    {
        $rows = collect($payload['assignments'] ?? [])->filter(fn($r) => is_array($r) && ($r['property_id'] ?? null) === static::PAIR['property_id'] && ($r['account'] ?? null) === static::PAIR['archive_account'] && ($r['marketplace_url'] ?? null) === 'https://www.facebook.com/marketplace/item/' . static::PAIR['archive_item'] . '/' && ($r['status'] ?? null) === 'published' && ($r['approval_status'] ?? null) === 'approved');
        if ($rows->count() !== 1) {
            $this->fail('Exact original published archive reference berubah/hilang/ambigu; jangan menebak alias.');
        }
        return $rows->first();
    }
    private function canonical(): FbMarketplaceListing
    {
        $row = FbMarketplaceListing::where('item_id', static::PAIR['canonical_item'])->first();
        $property = Property::withTrashed()->find(static::PAIR['property_id']);
        if (!$property || $property->trashed() || $property->status !== 'Published' || !$row || $row->property_id !== static::PAIR['property_id'] || $row->seller_id !== static::PAIR['seller_id'] || $row->url !== 'https://www.facebook.com/marketplace/item/' . static::PAIR['canonical_item'] . '/' || $row->protected || $row->status !== 'active' || !$row->approval_verified || !$row->owner_verified_at || !$row->buyer_verified_at || !$row->observed_at || $row->buyer_seller_id !== static::PAIR['buyer_seller_id'] || FbMarketplaceListing::where('item_id', static::PAIR['archive_item'])->exists()) {
            $this->fail(\App\Support\RuntimePolicy::text('extension.texts.T_44d6af554b7368c3a592adae') . static::PAIR['property_id'] . ' active owner+buyer verified tanpa proteksi/konflik. Jangan merge native offer terpisah atau mengubah skip.');
        }
        return $row;
    }
    public function preview(array $proof): array
    {
        Validator::make($proof, ['owner_at' => 'required|date', 'buyer_at' => 'required|date'])->validate();
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->firstOrFail();
        $row = $this->canonical();
        foreach (['owner_at', 'buyer_at'] as $key) {
            $at = CarbonImmutable::parse($proof[$key]);
            if ($at->isFuture() || $at->lt(now()->subDay()) || $at->lt($row->observed_at)) {
                $this->fail('Periksa ulang original URL owner Edit/product dan buyer exact canonical setelah observasi terakhir; waktu nyata dalam24jam.');
            }
        }
        $preview = ['policy' => static::KEY, 'pair' => static::PAIR, 'pair_sha256' => $this->digest(static::PAIR), 'archive_row_sha256' => $this->digest($this->archiveRow($archive->payload)), 'archive_payload_sha256' => $this->digest($archive->payload), 'canonical_id' => $row->id, 'canonical_version' => $row->version, 'canonical_sha256' => $this->digest($row->toArray()), 'owner_at' => CarbonImmutable::parse($proof['owner_at'])->toIso8601String(), 'buyer_at' => CarbonImmutable::parse($proof['buyer_at'])->toIso8601String(), 'evidence' => static::EVIDENCE, 'external_writes' => 0, 'approval_changes' => 0, 'archive_changes' => 0];
        $preview['fingerprint'] = $this->digest($preview);
        return $preview;
    }
    public function apply(array $proof, string $fingerprint): array
    {
        return DB::transaction(function () use ($proof, $fingerprint) {
            Property::withTrashed()->lockForUpdate()->findOrFail(static::PAIR['property_id']);
            RecurringIssueState::where('key', 'marketplace-properties')->lockForUpdate()->firstOrFail();
            FbMarketplaceListing::where('item_id', static::PAIR['canonical_item'])->lockForUpdate()->firstOrFail();
            if ($existing = RecurringIssueState::where('key', static::KEY)->first()) {
                if (!hash_equals($existing->payload['fingerprint'] ?? '', $fingerprint)) {
                    $this->fail('Receipt immutable; bukan reset/retarget. Baca receipt yang sudah tersimpan.');
                }
                return $existing->payload;
            }
            $preview = $this->preview($proof);
            if (!hash_equals($preview['fingerprint'], $fingerprint)) {
                $this->fail('Preview berubah; muat ulang dan verifikasi lagi sebelum konfirmasi.');
            }
            $receipt = [...$preview, 'applied_at' => now()->toIso8601String(), 'actor_id' => auth()->id()];
            RecurringIssueState::create(['key' => static::KEY, 'payload' => $receipt]);
            return RecurringIssueState::where('key', static::KEY)->firstOrFail()->payload;
        });
    }
    /** Read-only; later negative status/protection/mapping or archive conflict fails closed.
     * Positive refreshes do not erase an already-proven immutable URL identity. */
    public function link(int $propertyId): ?array
    {
        if ($propertyId !== static::PAIR['property_id'] || !$receipt = RecurringIssueState::where('key', static::KEY)->first()?->payload) {
            return null;
        }
        $unsigned = $receipt;
        unset($unsigned['fingerprint'], $unsigned['applied_at'], $unsigned['actor_id']);
        $pair = $receipt['pair'] ?? null;
        $shapeValid = is_array($pair) && count($pair) === count(static::PAIR) && count($unsigned) === count(self::SIGNED_FIELDS) && !array_diff(self::SIGNED_FIELDS, array_keys($unsigned));
        $ordered = [];
        foreach (self::SIGNED_FIELDS as $field) {
            $ordered[$field] = $unsigned[$field] ?? null;
        }
        // array_replace retains the original signing order; strict comparison
        // still rejects changed values/types and any added pair fields.
        $ordered['pair'] = is_array($pair) ? array_replace(static::PAIR, $pair) : null;
        $valid = $shapeValid && $ordered['pair'] === static::PAIR && hash_equals($this->digest(static::PAIR), $receipt['pair_sha256'] ?? '') && hash_equals($this->digest($ordered), $receipt['fingerprint'] ?? '');
        try {
            $row = $this->canonical();
            $archive = RecurringIssueState::where('key', 'marketplace-properties')->firstOrFail();
            $valid = $valid && $row->id === ($receipt['canonical_id'] ?? null) && hash_equals($this->digest($this->archiveRow($archive->payload)), $receipt['archive_row_sha256'] ?? '');
        } catch (ValidationException|ModelNotFoundException) {
            $valid = false;
        }
        return [...$receipt, 'valid' => $valid];
    }
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['legacyAlias' => $message]);
    }
}
