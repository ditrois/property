<?php

namespace App\Services;

/** Two exact owner-reported archive dispositions; never an alias or blanket reset. */
class FbMarketplacePakyan246Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_0ad7d2c1bbdf9a495353fb22;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_3ebea11266fcf99071c3a664'))), true, flags: JSON_THROW_ON_ERROR);
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_374a1127122be32d4fa0fd65');
    }
}
