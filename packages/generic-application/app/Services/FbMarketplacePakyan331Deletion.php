<?php

namespace App\Services;

/** #2328 only: the separately confirmed original September offer, not an alias. */
class FbMarketplacePakyan331Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_0e764b338b8d34ecd31f57b4;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_1c2208893a3d5930780ff285'))), true, flags: JSON_THROW_ON_ERROR);
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_e25bb282d712fae7271afbbd');
    }
}
