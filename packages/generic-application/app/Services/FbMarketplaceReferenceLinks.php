<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Explicit, append-only proof of a group-only reference recovered through Facebook's
 * own destination flow. Never a generic duplicate merge, status change or deletion. */
class FbMarketplaceReferenceLinks
{
    public const GUIDANCE = 'Referensi group-only boleh dihitung bersama exact Marketplace hasil pemulihan hanya dengan receipt link terverifikasi di inventaris web. Kedua URL/status/histori tetap; bukan approval group atau reset slot. Kesamaan judul/foto saja bukan bukti link. Jangan repost.';

    public function preview(int $referenceId, array $input): array
    {
        Validator::make($input, [
            'marketplace_url' => 'required|string|max:500', 'group_url' => 'required|string|max:500',
            'owner_at' => 'required|date', 'buyer_at' => 'required|date',
            'buyer_seller_id' => 'required|string', 'evidence' => 'required|string|min:40|max:10000',
        ])->validate();
        $workflow = app(FbMarketplaceWorkflow::class);
        $reference = FbMarketplaceListing::findOrFail($referenceId);
        $marketplace = FbMarketplaceListing::where('item_id', $workflow->itemId($input['marketplace_url']))->firstOrFail();
        $property = Property::withTrashed()->findOrFail($reference->property_id);
        $this->assertPair($reference, $marketplace, $property);
        if (DB::table('fb_marketplace_reference_links')->whereIn('reference_id', [$reference->id, $marketplace->id])
            ->orWhereIn('marketplace_id', [$reference->id, $marketplace->id])->exists()) {
            $this->fail('Salah satu item sudah memiliki receipt. Tidak boleh retarget, rantai atau menggabungkan offer independen.');
        }
        if (! preg_match('~^https://www\.facebook\.com/groups/([1-9][0-9]*)/permalink/([1-9][0-9]*)/?$~', $input['group_url'])) {
            $this->fail('Gunakan exact permalink group asli; bukan URL listing/judul/foto saja.');
        }
        $buyerSeller = $input['buyer_seller_id'];
        if ($buyerSeller === $reference->seller_id || ! isset($workflow->profiles()[$buyerSeller])) {
            $this->fail('Bukti buyer harus profil terpetakan yang berbeda.');
        }
        foreach (['owner_at', 'buyer_at'] as $key) {
            $at = CarbonImmutable::parse($input[$key]);
            if ($at->isFuture() || $at->lt(now()->subDay()) || ! $reference->observed_at || $at->lt($reference->observed_at)
                || ! $marketplace->observed_at || $at->lt($marketplace->observed_at)) {
                $this->fail('Periksa kembali hubungan destination dan buyer setelah observasi terakhir; waktu nyata dalam 24 jam, bukan tanggal tebakan.');
            }
        }
        $receipt = ['policy' => 'verified-group-marketplace-recovery-v1',
            'reference_id' => $reference->id, 'reference_item' => $reference->item_id, 'reference_url' => $reference->url,
            'reference_version' => $reference->version, 'marketplace_id' => $marketplace->id,
            'marketplace_item' => $marketplace->item_id, 'marketplace_url' => $marketplace->url,
            'marketplace_version' => $marketplace->version, 'property_id' => $property->id, 'seller_id' => $reference->seller_id,
            'source_hash' => hash('sha256', json_encode($workflow->snapshot($property), JSON_THROW_ON_ERROR)),
            'group_url' => rtrim($input['group_url'], '/').'/',
            'owner_at' => CarbonImmutable::parse($input['owner_at'])->toIso8601String(),
            'buyer_at' => CarbonImmutable::parse($input['buyer_at'])->toIso8601String(),
            'buyer_seller_id' => $buyerSeller, 'evidence' => trim($input['evidence']),
            'external_writes' => 0, 'approval_changes' => 0];
        $receipt['fingerprint'] = hash('sha256', json_encode($receipt, JSON_THROW_ON_ERROR));

        return $receipt;
    }

    public function apply(int $referenceId, array $input, string $fingerprint): array
    {
        return DB::transaction(function () use ($referenceId, $input, $fingerprint) {
            $reference = FbMarketplaceListing::findOrFail($referenceId);
            Property::withTrashed()->lockForUpdate()->findOrFail($reference->property_id);
            // Same lock order as observation saves: property first, then listing IDs.
            $targetItem = app(FbMarketplaceWorkflow::class)->itemId($input['marketplace_url'] ?? '');
            FbMarketplaceListing::where(fn ($q) => $q->where('id', $referenceId)->orWhere('item_id', $targetItem))
                ->orderBy('id')->lockForUpdate()->get();
            $existing = DB::table('fb_marketplace_reference_links')->where('reference_id', $referenceId)->first();
            if ($existing) {
                if (! hash_equals($existing->fingerprint, $fingerprint)) {
                    $this->fail('Receipt ini immutable; tidak boleh retarget.');
                }

                return json_decode($existing->receipt, true, flags: JSON_THROW_ON_ERROR);
            }
            $receipt = $this->preview($referenceId, $input);
            if (! hash_equals($receipt['fingerprint'], $fingerprint)) {
                $this->fail('Preview berubah. Muat ulang dan verifikasi exact kedua URL sebelum konfirmasi.');
            }
            DB::table('fb_marketplace_reference_links')->insert([
                'reference_id' => $referenceId, 'marketplace_id' => $receipt['marketplace_id'],
                'property_id' => $receipt['property_id'], 'seller_id' => $receipt['seller_id'],
                'reference_version' => $receipt['reference_version'], 'fingerprint' => $fingerprint,
                'receipt' => json_encode($receipt, JSON_THROW_ON_ERROR), 'actor_id' => auth()->id(), 'created_at' => now(),
            ]);

            return json_decode(DB::table('fb_marketplace_reference_links')->where('fingerprint', $fingerprint)->value('receipt'), true, flags: JSON_THROW_ON_ERROR);
        });
    }

    private function assertPair(FbMarketplaceListing $reference, FbMarketplaceListing $marketplace, Property $property): void
    {
        $workflow = app(FbMarketplaceWorkflow::class);
        if ($reference->id === $marketplace->id || $reference->property_id !== $marketplace->property_id
            || $reference->seller_id !== $marketplace->seller_id || ! isset($workflow->profiles()[$reference->seller_id])
            || $reference->protected || $marketplace->protected || $reference->legacy || $reference->status !== 'unknown'
            || $reference->approval_verified || $reference->submitted_at !== null
            || $property->trashed() || $property->status !== 'Published' || $property->hide_price
            || $marketplace->status !== 'active' || ! $marketplace->approval_verified || ! $marketplace->baseline_verified
            || ! $marketplace->owner_verified_at || ! $marketplace->buyer_verified_at
            || $marketplace->buyer_seller_id === $marketplace->seller_id || ! isset($workflow->profiles()[$marketplace->buyer_seller_id])
            || collect($marketplace->source_snapshot)->sortKeys()->all() !== collect($workflow->snapshot($property))->sortKeys()->all()) {
            $this->fail('Hanya group-only unknown nonlegacy tanpa waktu submit dan exact Marketplace aktif terverifikasi dengan baseline current, properti/profil sama, tanpa skip/hold. Status/histori tidak diubah.');
        }
        foreach (DB::table('fb_marketplace_listing_events')->where('listing_id', $reference->id)->cursor() as $event) {
            foreach (['before', 'after'] as $side) {
                $state = json_decode($event->$side ?? 'null', true, flags: JSON_THROW_ON_ERROR);
                if ($state && (($state['status'] ?? 'unknown') !== 'unknown' || ! empty($state['submitted_at']) || ! empty($state['approval_verified']))) {
                    $this->fail('Histori referensi pernah menunjukkan submission/approval/status Marketplace lain; jangan melepas slot melalui link group-only.');
                }
            }
        }
    }

    /** Read-only receipts. Invalidated reference versions fail closed; canonical
     * status still consumes its own slot and enforces review/rejection barriers. */
    public function forProperty(int $propertyId): array
    {
        $links = DB::table('fb_marketplace_reference_links')->where('property_id', $propertyId)->get();
        if ($links->isEmpty()) {
            return [];
        }
        $rows = FbMarketplaceListing::whereIn('id', $links->pluck('reference_id')->merge($links->pluck('marketplace_id')))->get()->keyBy('id');

        return $links->map(function ($link) use ($rows, $propertyId) {
            $ref = $rows->get($link->reference_id);
            $target = $rows->get($link->marketplace_id);
            $receipt = json_decode($link->receipt, true, flags: JSON_THROW_ON_ERROR);
            $valid = $ref && $target && $ref->property_id === $propertyId && $target->property_id === $propertyId
                && $ref->seller_id === $link->seller_id && $target->seller_id === $link->seller_id
                && $ref->item_id === $receipt['reference_item'] && $target->item_id === $receipt['marketplace_item']
                && $ref->version === $link->reference_version && $ref->status === 'unknown' && ! $ref->approval_verified
                && ! $ref->protected && ! $target->protected && ! $ref->legacy && $ref->submitted_at === null
                && ($target->status !== 'active' || $target->approval_verified);

            return [...$receipt, 'valid' => (bool) $valid];
        })->all();
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['referenceLink' => $message]);
    }
}
