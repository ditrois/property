<?php

namespace App\Services;

/** Three exact owner-authorized references, never a general deleted-slot reset. */
class FbMarketplaceNiWayan363Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_5546be0cfceb17c473b04d9f;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_ec1429978d3cdb45dd29702e'))), true, flags: JSON_THROW_ON_ERROR);
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_2154b760b5aa00a195f7eb12');
    }
}
