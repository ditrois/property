<?php

namespace App\Services;

class FbMarketplacePakyan279Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_fc6b72a9ef93201ee9c5bf16;
    public function manifest(): array
    {
        return ['version' => self::KEY, 'seller_id' => \App\Support\RuntimePolicy::text('extension.texts.T_2bf8f65a834ff048ae427888'), 'owner_decision_date' => '2026-12-02', 'authority' => self::GUIDANCE, 'items' => [['property_id' => 279, 'item_id' => \App\Support\RuntimePolicy::text('extension.texts.T_df389db6bc31a8903e6b673c')], ['property_id' => 279, 'item_id' => \App\Support\RuntimePolicy::text('extension.texts.T_48ec3b4b04e41d197a11487d')]]];
    }
    protected function deletionEvidence(): string
    {
        return self::GUIDANCE;
    }
}
