<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use Illuminate\Validation\ValidationException;
/** One newly confirmed archival reference; prior native dispositions stay intact. */
class FbMarketplacePakyan259Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_8b39cfc55b3256d76eee9063;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_c8dfcfb76d2f8c18990b9171'))), true, flags: JSON_THROW_ON_ERROR);
    }
    public function preview(): array
    {
        $this->assertArchiveOnly();
        return parent::preview();
    }
    public function apply(string $fingerprint): array
    {
        if (!$this->receipt()) {
            $this->assertArchiveOnly();
        }
        // Parent rechecks the entire preview under locks. A concurrent native
        // import changes its fingerprint and cannot turn this into a row edit.
        return parent::apply($fingerprint);
    }
    private function assertArchiveOnly(): void
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        if (FbMarketplaceListing::where('item_id', \App\Support\RuntimePolicy::text('extension.texts.T_c5480c20e534ce89f2a2b422'))->exists()) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Referensi arsip Pakyan259 sudah memiliki native row; rekonsiliasi terlebih dahulu, jangan mengubahnya lewat receipt archive-only.']);
        }
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_0660b8ad86a1c9ed24312b85');
    }
}
