<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
/** Two exact owner-reported deletions for AE3, not a general capacity reset. */
class FbMarketplaceNiWayan374Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_4bc770522faae3e1d2161961;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_98428054af21d39e0cdec0be'))), true, flags: JSON_THROW_ON_ERROR);
    }
    public function preview(): array
    {
        $preview = parent::preview();
        if ($preview['native_count'] !== 2 || $preview['excluded'] !== []) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Kedua exact Ni374 harus cocok dan tidak terproteksi/berubah; jangan apply sebagian.']);
        }
        return $preview;
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_9474f55ffd2089f019cdcf03');
    }
}
