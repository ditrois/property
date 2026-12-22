<?php

namespace App\Services;

/** Three exact owner-reported deletions for #2307; no general capacity reset. */
class FbMarketplaceNiWayan356Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_cf1e235be17fcc263c31b9b4;
    public function manifest(): array
    {
        return ['version' => self::KEY, 'seller_id' => \App\Support\RuntimePolicy::text('extension.texts.T_a585346414eebd5e11452848'), 'owner_decision_date' => '2026-12-03', 'authority' => \App\Support\RuntimePolicy::text('extension.texts.T_adc5fe2a10a35173fce20c5e'), 'items' => [['property_id' => 356, 'item_id' => \App\Support\RuntimePolicy::text('extension.texts.T_7976772809364a2c307e8072')], ['property_id' => 356, 'item_id' => \App\Support\RuntimePolicy::text('extension.texts.T_202ecdd07459559b6a38823d')], ['property_id' => 356, 'item_id' => \App\Support\RuntimePolicy::text('extension.texts.T_18199529980349791e2ec2b2')]]];
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_62e31552766526409cbd5200');
    }
}
