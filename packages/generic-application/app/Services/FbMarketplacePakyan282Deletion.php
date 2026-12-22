<?php

namespace App\Services;

/** Owner's exact factual disposition; not Facebook verification or upload authority. */
class FbMarketplacePakyan282Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_e7f790b113d997abd2ba4dd8;
    public function manifest(): array
    {
        return ['version' => self::KEY, 'seller_id' => \App\Support\RuntimePolicy::text('extension.texts.T_2bf8f65a834ff048ae427888'), 'owner_decision_date' => '2026-12-02', 'authority' => self::GUIDANCE, 'items' => [['property_id' => 282, 'item_id' => \App\Support\RuntimePolicy::text('extension.texts.T_d115a2f17bce6306560e8d30')], ['property_id' => 282, 'item_id' => \App\Support\RuntimePolicy::text('extension.texts.T_1ba2d0b022babe9745b007dd')]]];
    }
    protected function deletionEvidence(): string
    {
        return self::GUIDANCE;
    }
}
