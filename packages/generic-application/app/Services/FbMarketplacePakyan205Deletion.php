<?php

namespace App\Services;

/** Owner disposition for one exact archived Tulikup offer, not an alias/reset. */
class FbMarketplacePakyan205Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_034d45a37ef66d7b862360c4;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_e41753f89e9f4ee5d1d7c9cc'))), true, flags: JSON_THROW_ON_ERROR);
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_943e0c8f5f8f6166a7e20d3b');
    }
}
