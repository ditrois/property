<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use Illuminate\Validation\ValidationException;
/** One newly confirmed archival reference; prior native dispositions stay intact. */
class FbMarketplacePakyan275Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_cd44d43b2924bdc5510edf7c;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_de473a71f4bd7e0a476268b6'))), true, flags: JSON_THROW_ON_ERROR);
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
        if (FbMarketplaceListing::where('item_id', \App\Support\RuntimePolicy::text('extension.texts.T_a0b0a6ea52e59ee5c6b6d6b8'))->exists()) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Referensi arsip Pakyan275 sudah memiliki native row; rekonsiliasi terlebih dahulu, jangan mengubahnya lewat receipt archive-only.']);
        }
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . \App\Support\RuntimePolicy::text('extension.texts.T_afc90a1ac3d8aa479e95bcd7');
    }
}
