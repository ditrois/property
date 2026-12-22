<?php

namespace App\Services;

/** Exact native references confirmed deleted by the owner in #2336 work. */
class FbMarketplacePakyan315Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_e30731d8f09905c1384e0b95;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_5d9771a1ad744695dc728e65'))), true, flags: JSON_THROW_ON_ERROR);
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_3be6993f9420e27738448388');
    }
}
