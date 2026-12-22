<?php

namespace App\Services;

/** One exact owner-authorized disposition, not a general deleted-slot reset. */
class FbMarketplaceNiWayan327Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_eb509d6955368179604a19f7;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_f49e5ec0a106138d17e1c172'))), true, flags: JSON_THROW_ON_ERROR);
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_536e680666b94885915b1bf2');
    }
}
