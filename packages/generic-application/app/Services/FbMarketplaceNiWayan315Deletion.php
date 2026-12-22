<?php

namespace App\Services;

/** One exact owner decision; never a general deleted-slot reset. */
class FbMarketplaceNiWayan315Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_e212b195c28b07e8b62d60c2;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_b2a7cc4fd93b0d46b23a0e29'))), true, flags: JSON_THROW_ON_ERROR);
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_c8ae2461a2d2476d54b25ccc');
    }
}
