<?php

namespace App\Services;

class FbMarketplacePakyan277Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_c51430e53707fc095cb86310;
    public function manifest(): array
    {
        return ['version' => self::KEY, 'seller_id' => \App\Support\RuntimePolicy::text('extension.texts.T_2bf8f65a834ff048ae427888'), 'owner_decision_date' => '2026-12-02', 'authority' => self::GUIDANCE, 'items' => [['property_id' => 277, 'item_id' => \App\Support\RuntimePolicy::text('extension.texts.T_722849a121074d49da1b6584')]]];
    }
    protected function deletionEvidence(): string
    {
        return self::GUIDANCE;
    }
}
