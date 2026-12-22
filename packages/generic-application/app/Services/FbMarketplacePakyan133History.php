<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\RecurringIssueState;
use Illuminate\Validation\ValidationException;
/** Exact owner facts, separate from the immutable24November deletion receipt. */
class FbMarketplacePakyan133History extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_8e0805e7480452886b88cde0;
    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path(\App\Support\RuntimePolicy::text('extension.texts.T_b93eddb88a6ceecccd88f791'))), true, flags: JSON_THROW_ON_ERROR);
    }
    public function preview(): array
    {
        $this->assertExactArchive();
        return parent::preview();
    }
    public function apply(string $fingerprint): array
    {
        if (!$this->receipt()) {
            $this->assertExactArchive();
        }
        // Parent locks/re-fingerprints archive, sources and native identities;
        // concurrent import cannot turn an archive-only decision into a row edit.
        return parent::apply($fingerprint);
    }
    private function assertExactArchive(): void
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        if (FbMarketplaceListing::where('item_id', \App\Support\RuntimePolicy::text('extension.texts.T_5b5a015158f841cb529c44c2'))->exists()) {
            $this->fail('July reference now has a native row; reconcile before applying archive-only decision.');
        }
        $rows = collect(RecurringIssueState::where('key', 'marketplace-properties')->first()?->payload['assignments'] ?? []);
        $exact = $rows->filter(fn($a) => is_array($a) && ($a['property_id'] ?? null) === 133 && ($a['account'] ?? null) === \App\Support\RuntimePolicy::text('extension.texts.T_ee0d440fbd4ee292b501c90a'));
        $july = $exact->filter(fn($a) => ($a['date'] ?? null) === '2026-07-31' && ($a['marketplace_url'] ?? null) === \App\Support\RuntimePolicy::text('extension.texts.T_55c7c8a1b5a1030086c47e36') && ($a['status'] ?? null) === 'published' && ($a['approval_status'] ?? null) === 'approved' && ($a['assigned_at'] ?? null) === '2026-07-31T00:00:56.472Z' && ($a['published_at'] ?? null) === '2026-07-31T07:18:20.000Z');
        $august = $exact->filter(fn($a) => ($a['date'] ?? null) === '2026-08-26');
        if ($july->count() !== 1 || $august->count() !== 1) {
            $this->fail('Exact July/August archive missing or ambiguous; preserve all records.');
        }
        $a = $august->first();
        if (($a['status'] ?? null) !== 'assigned' || ($a['approval_status'] ?? null) !== 'pending' || ($a['assigned_at'] ?? null) !== '2026-08-25T23:24:04.500Z' || filled($a['marketplace_url'] ?? null) || filled($a['url'] ?? null) || filled($a['published_at'] ?? null) || filled($a['submission_attempted_at'] ?? null) || filled($a['submitted_at'] ?? null) || filled($a['listing_submission_verified_at'] ?? null)) {
            $this->fail('August archive now contains submission evidence or changed identity; do not waive it.');
        }
    }
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['ownerDeletion' => $message]);
    }
}
