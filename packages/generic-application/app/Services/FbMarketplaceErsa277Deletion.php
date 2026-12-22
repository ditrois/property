<?php

namespace App\Services;

class FbMarketplaceErsa277Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_7239233a9bf2dda0562c2d34;
    public function manifest(): array
    {
        return ['version' => self::KEY, 'seller_id' => \App\Support\RuntimePolicy::text('extension.texts.T_3401577f4ecddbc948cc4286'), 'owner_decision_date' => '2026-12-02', 'authority' => self::GUIDANCE, 'items' => [['property_id' => 277, 'item_id' => \App\Support\RuntimePolicy::text('extension.texts.T_10971d3a35de15c6d89ba778')]]];
    }
    protected function deletionEvidence(): string
    {
        return self::GUIDANCE;
    }
}
