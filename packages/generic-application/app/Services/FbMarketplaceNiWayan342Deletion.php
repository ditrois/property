<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
/** Exact #2320 decision; never a general rejection waiver or deleted-slot reset. */
class FbMarketplaceNiWayan342Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_d348fdfbf8fda256b1491c1b;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_8dcc7a8b681ce526c01a5fa1'))), true, flags: JSON_THROW_ON_ERROR);
    }
    /** C remains in capacity/history. Only its exact, explicitly retained rejection is exempt. */
    public function permitsPreservedRejection(string $seller, int $property, string $item, string $status): bool
    {
        if ($seller !== \App\Support\RuntimePolicy::text('extension.texts.T_a585346414eebd5e11452848') || $property !== 342 || $item !== \App\Support\RuntimePolicy::text('extension.texts.T_8d6f120ef22ade48341dd435') || $status !== 'rejected') {
            return false;
        }
        $items = $this->releasedItems();
        if (count($items) !== 2 || array_column($items, 'item_id') !== [\App\Support\RuntimePolicy::text('extension.texts.T_e7b4784ddaee6898d5d72647'), \App\Support\RuntimePolicy::text('extension.texts.T_6e578c2334a6e09eb458c8d1')]) {
            return false;
        }
        return FbMarketplaceListing::where('seller_id', $seller)->where('property_id', $property)->whereIn('item_id', array_column($items, 'item_id'))->where('status', 'deleted')->where('protected', false)->count() === 2;
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_7ab1149607109b1bafdc9557');
    }
}
