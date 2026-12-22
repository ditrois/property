<?php

namespace App\Services;

/** Two exact owner-reported references, preserving any unproven alias relationship. */
class FbMarketplacePakyan263Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_53269aa2a9efe32f4244623a;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_dfe93ee345d5374c02f6e646'))), true, flags: JSON_THROW_ON_ERROR);
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_c99ad06d804f176174754c1b');
    }
}
