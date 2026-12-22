<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\RecurringIssueState;
/** #2314 only: two deleted references, one retained rejected C, ceiling4/target3. */
class FbMarketplaceNiWayan348Continuation extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_5d682b4714afc2875596b0b4;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_64520581506de1696be0ba35'))), true, flags: JSON_THROW_ON_ERROR);
    }
    public function continuationValid(): bool
    {
        $receipt = $this->receipt();
        $items = $this->releasedItems();
        if (!$receipt || count($items) !== 2 || array_column($items, 'item_id') !== self::DELETED || collect($items)->contains(fn($i) => ($i['seller_id'] ?? null) !== self::SELLER || ($i['property_id'] ?? null) !== 348)) {
            return false;
        }
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->first();
        if (!$archive || !hash_equals($receipt['state_sha256']['marketplace-properties'] ?? '', hash('sha256', $archive->getRawOriginal('payload')))) {
            return false;
        }
        $c = collect($archive->payload['assignments'] ?? [])->filter(fn($a) => ($a['property_id'] ?? null) === 348 && ($a['account'] ?? null) === 'Devi Property Bali' && ($a['marketplace_url'] ?? null) === 'https://www.facebook.com/marketplace/item/' . self::REJECTED_C . '/');
        if ($c->count() !== 1 || ($c->first()['approval_status'] ?? null) !== 'rejected' || ($c->first()['accepted_existing_offer_resolution']['disposition'] ?? null) !== 'accepted_existing_offer_by_user') {
            return false;
        }
        return FbMarketplaceListing::where('seller_id', self::SELLER)->where('property_id', 348)->whereIn('item_id', self::DELETED)->where('status', 'deleted')->where('protected', false)->count() === 2;
    }
    public function permitsPreservedRejection(string $seller, int $property, string $item, string $status): bool
    {
        return $seller === self::SELLER && $property === 348 && $item === self::REJECTED_C && $status === 'rejected' && $this->continuationValid();
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_63af3ccc953036fb8bbf9e58');
    }
}
