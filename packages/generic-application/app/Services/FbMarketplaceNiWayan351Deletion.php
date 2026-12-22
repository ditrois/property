<?php

namespace App\Services;

/** Only the exact owner-confirmed unavailable RA2 B offer; preserve its original clocks/history. */
class FbMarketplaceNiWayan351Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_9b9635bdc0aaac4d15f801c7;
    public function manifest(): array
    {
        return ['version' => self::KEY, 'seller_id' => \App\Support\RuntimePolicy::text('extension.texts.T_a585346414eebd5e11452848'), 'owner_decision_date' => '2026-12-03', 'authority' => self::GUIDANCE, 'items' => [['property_id' => 351, 'item_id' => \App\Support\RuntimePolicy::text('extension.texts.T_21d36dee18e9d29a8e0ccbb6')]]];
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . '. ' . self::GUIDANCE;
    }
}
