<?php

namespace App\Services\RecurringIssues;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Presentation only. Writers still read and verify the live ledger under their existing lock. */
class MarketplaceMonitorSnapshot
{
    public function read(string $key): array
    {
        abort_unless(in_array($key, MarketplaceLedgerEditor::KEYS, true), 422);
        $raw = DB::table('recurring_issue_states')->where('key', $key)->value('payload');
        if ($raw === null) {
            return ['summary' => [], 'json' => '', 'report' => null];
        }

        // Chunk manifests are small; exact stored bytes, not updated_at, select
        // the cache entry. A planner/edit publishes a new pointer immediately.
        return Cache::remember('marketplace-monitor-v1:'.hash('sha256', $key.':'.$raw), 600, function () use ($raw) {
            $payload = app(RecurringStateStorage::class)->decode($raw);
            $summary = app(MarketplaceLedgerEditor::class)->summary($payload);

            return [
                'summary' => $summary,
                'json' => $summary['bytes'] <= MarketplaceLedgerEditor::INLINE_BYTES
                    ? json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '',
                'report' => $payload['marketplace_planner_report'] ?? null,
            ];
        });
    }
}
