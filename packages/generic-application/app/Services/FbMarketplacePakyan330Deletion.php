<?php

namespace App\Services;

/** #2329 only: one exact owner-confirmed deletion, never a general slot reset. */
class FbMarketplacePakyan330Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_a093a8bb0fdbe65979624d34;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_38a3ddaff8df2db48add4ebd'))), true, flags: JSON_THROW_ON_ERROR);
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_cc8fd75c789cdc9ffb76b4a3');
    }
}
