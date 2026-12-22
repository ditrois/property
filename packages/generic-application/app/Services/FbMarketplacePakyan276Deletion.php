<?php

namespace App\Services;

class FbMarketplacePakyan276Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_ee208f0bcc08617b8f6add23;
    public function manifest(): array
    {
        return ['version' => self::KEY, 'seller_id' => \App\Support\RuntimePolicy::text('extension.texts.T_2bf8f65a834ff048ae427888'), 'owner_decision_date' => '2026-12-02', 'authority' => self::GUIDANCE, 'items' => [['property_id' => 276, 'item_id' => \App\Support\RuntimePolicy::text('extension.texts.T_1fcd9e4d2f33c30b9560d0bf')], ['property_id' => 276, 'item_id' => \App\Support\RuntimePolicy::text('extension.texts.T_fd27cc8c14eb7430780ed21b'), 'archive_only' => true]]];
    }
    protected function deletionEvidence(): string
    {
        return self::GUIDANCE;
    }
}
