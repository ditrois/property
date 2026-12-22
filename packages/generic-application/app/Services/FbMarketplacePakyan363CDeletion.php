<?php

namespace App\Services;

/** Exact owner disposition for one unavailable archival reference; no general reset. */
class FbMarketplacePakyan363CDeletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_8315f8b6e659ea2b6fe2bdeb;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_828d84b9cf360ae02cf98f9f'))), true, flags: JSON_THROW_ON_ERROR);
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_929a5f4c71254086a8123e09');
    }
}
