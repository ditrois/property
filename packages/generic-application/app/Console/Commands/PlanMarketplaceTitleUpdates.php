<?php

namespace App\Console\Commands;

use App\Models\MarketplacePropertyCode;
use App\Models\Property;
use App\Models\RecurringIssueState;
use App\Services\RecurringIssues\MarketplaceInventory;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class PlanMarketplaceTitleUpdates extends Command
{
    protected $signature = 'marketplace:plan-title-updates';

    protected $description = 'Read-only legacy suffix-only proposal; no truncation, variant allocation, Facebook or ledger writes';

    public function handle(MarketplaceInventory $inventory): int
    {
        $ledger = RecurringIssueState::where('key', 'marketplace-properties')->first()?->payload ?? ['assignments' => []];
        $inventory->validate($ledger);
        $rows = [];
        foreach ($ledger['marketplace_inventory']['profiles'] ?? [] as $profile) {
            foreach ($profile['offers'] as $offer) {
                $p = Property::withTrashed()->find($offer['property_id']);
                $code = MarketplacePropertyCode::where('property_id', $offer['property_id'])->value('code');
                $old = $offer['title'] ?? '';
                $reason = null;
                $outcome = 'proposal';
                $proposed = null;
                if (! $profile['complete'] || CarbonImmutable::parse($profile['verified_at'])->lt(now()->subDay())) {
                    $reason = 'Refresh complete owner inventory before any edit.';
                } elseif (! $p || $p->trashed() || $p->status !== 'Published' || $offer['status'] !== 'active') {
                    $reason = 'Source/offer is not verified Published and active; preserve it.';
                } elseif (! $code || ! is_string($old) || trim($old) === '') {
                    $reason = 'Allocated code or full original title missing.';
                } elseif (preg_match('/\['.preg_quote($code, '/').'(?:-[ABC])?\]$/u', $old)) {
                    $outcome = 'already_correct_no_save';
                } elseif (preg_match('/\[[A-Z0-9]{3}(?:-[ABC])?\]/u', $old)) {
                    $reason = 'Existing code conflicts or is nonterminal; explicit review required.';
                } elseif (mb_strlen($old.' ['.$code.']') > 100) {
                    $reason = 'Title limit; do not truncate or rewrite original.';
                } else {
                    $proposed = $old.' ['.$code.']';
                }
                $rows[] = [
                    'account' => $profile['account'], 'facebook_url' => $profile['facebook_url'],
                    'property_id' => $offer['property_id'], 'marketplace_url' => $offer['marketplace_url'],
                    'old_title' => $old, 'proposed_title' => $proposed, 'outcome' => $reason ? 'held' : $outcome,
                    'reason' => $reason, 'human_approval_required' => $proposed !== null,
                ];
            }
        }
        $this->line(json_encode(['read_only' => true, 'mode' => 'legacy_code_suffix_only',
            'profiles_checked' => count($ledger['marketplace_inventory']['profiles'] ?? []),
            'note' => 'No variant assignment, trimming, title rewriting or inventory/approval writes. Excess old offers are preserved; new-posting capacity remains separately guarded.',
            'rows' => $rows,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
