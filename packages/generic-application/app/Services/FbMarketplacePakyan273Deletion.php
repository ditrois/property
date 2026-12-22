<?php

namespace App\Services;

use App\Models\RecurringIssueState;
use Illuminate\Validation\ValidationException;
/** Exact #2356 owner decisions, not a general reset for deleted offers. */
class FbMarketplacePakyan273Deletion extends FbMarketplaceOwnerDeletion
{
    use \App\RuntimeConfig\Generated\C_2ceca0e1edf428b128d772f3;
    public function manifest(): array
    {
        return ['seller_id' => \App\Support\RuntimePolicy::text('extension.texts.T_2bf8f65a834ff048ae427888'), 'authority' => self::AUTHORITY, 'items' => [['property_id' => 273, 'item_id' => \App\Support\RuntimePolicy::text('extension.texts.T_460d606a66afe705fcd3abf8')]], 'owner_reported_deleted_url_less_assignment' => self::RESERVATION];
    }
    private function reservationMatches(): bool
    {
        $rows = collect(RecurringIssueState::where('key', 'marketplace-properties')->first()?->payload['assignments'] ?? [])->filter(fn($r) => ($r['property_id'] ?? null) === 273 && ($r['account'] ?? null) === \App\Support\RuntimePolicy::text('extension.texts.T_ee0d440fbd4ee292b501c90a') && ($r['date'] ?? null) === '2026-08-25')->values();
        if ($rows->count() !== 1) {
            return false;
        }
        $row = $rows[0];
        foreach (self::RESERVATION as $field => $value) {
            if (($row[$field] ?? null) !== $value) {
                return false;
            }
        }
        return blank($row['marketplace_url'] ?? null) && blank($row['url'] ?? null) && blank($row['submission_attempted_at'] ?? null);
    }
    public function preview(): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        if (!$this->reservationMatches()) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Exact25August Pakyan273 assignment changed/missing; reconcile before applying.']);
        }
        return parent::preview();
    }
    public function apply(string $fingerprint): array
    {
        // Parent locks and fingerprints the complete immutable archive again.
        // Neither this decision nor the parent rewrites any assignment.
        if (!$this->receipt()) {
            $this->preview();
        }
        return parent::apply($fingerprint);
    }
    public function releasedItems(): array
    {
        // Later archive reconciliation must fail closed, not silently reuse a release.
        $items = parent::releasedItems();
        return $items && $this->reservationMatches() ? $items : [];
    }
    protected function deletionEvidence(): string
    {
        return 'OWNER-REPORTED DELETION / ' . self::KEY . '. ' . self::AUTHORITY . ' Original observations remain in append-only before/after events. No Facebook action was performed.';
    }
}
