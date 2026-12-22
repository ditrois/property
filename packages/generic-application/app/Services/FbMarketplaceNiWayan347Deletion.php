<?php

namespace App\Services;

/** #2315 only: three exact owner-confirmed deletions, preserving every historical event. */
class FbMarketplaceNiWayan347Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_2649adb7d6ed6b7dabf43ac9;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_2973fb1407a29d7ffbd79023'))), true, flags: JSON_THROW_ON_ERROR);
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_ed0ddfbce9006d09fb8166d8');
    }
}
