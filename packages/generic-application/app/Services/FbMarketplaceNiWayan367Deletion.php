<?php

namespace App\Services;

/** One exact owner-deleted Saba reference; not a blanket historical-slot reset. */
class FbMarketplaceNiWayan367Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_2a8080258db6b21757a8a2cd;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_e2a2b0bdc4ca020ed27c34d6'))), true, flags: JSON_THROW_ON_ERROR);
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_678a7fb17bc4fb166ad714f8');
    }
}
