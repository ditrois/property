<?php

namespace App\Services;

/** Two exact owner-reported references, preserving any unproven alias relationship. */
class FbMarketplacePakyan264Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_9048d0cedd0dd1c425e2a9b0;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_6d1af4bdde5a501824453772'))), true, flags: JSON_THROW_ON_ERROR);
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_42f8024995483dbb66e727b2');
    }
}
