<?php

namespace App\Services;

/** #2327 only: one exact owner-confirmed deletion, never a general slot reset. */
class FbMarketplacePakyan334Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_d0afa2337c79d93b17d19846;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_a25d8a27dae3521d4fc7ab1f'))), true, flags: JSON_THROW_ON_ERROR);
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_32c830daf8d3db9166019ff2');
    }
}
