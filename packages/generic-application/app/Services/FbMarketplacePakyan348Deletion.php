<?php

namespace App\Services;

/** Exact N7V owner disposition; never a general deleted-slot reset. */
class FbMarketplacePakyan348Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_eafaf2f3949010c5d772dd42;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_727b62a248f1a624ecfbd8fa'))), true, flags: JSON_THROW_ON_ERROR);
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_52b70f0240bec2f714077077');
    }
}
