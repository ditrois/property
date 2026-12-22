<?php

namespace App\Services\RecurringIssues;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Archive only old Sheet receipts, never assignments, offers, skips or current receipt. */
class MarketplaceReceiptArchive
{
    public const VERSION = 'marketplace-receipt-history-archive-v1';

    public const FIELDS = ['marketplace_sheet_reconciliation_history', 'marketplace_sheet_reconciliation_delta_history'];

    public function __construct(private MarketplaceLedgerEditor $editor, private RecurringStateStorage $storage) {}

    /** Read-only plan; private arrays must never be put in a page/session/ticket/log. */
    public function plan(string $key, string $base): array
    {
        abort_unless($key === 'marketplace-properties', 422);
        if (! config('recurring_issues.chunk_storage_writes', false)) {
            throw ValidationException::withMessages(['archive' => 'Arsip memerlukan bounded chunk writes aktif; jangan gunakan binding JSON besar.']);
        }
        $raw = DB::table('recurring_issue_states')->where('key', $key)->value('payload');
        abort_if($raw === null, 404);
        $payload = $this->storage->decode($raw);
        if (! hash_equals($this->editor->hash($payload), $base)) {
            throw ValidationException::withMessages(['archive' => 'Ledger berubah; unduh snapshot dan preview arsip ulang.']);
        }
        $history = [];
        foreach (self::FIELDS as $field) {
            $value = $payload[$field] ?? [];
            if (! is_array($value) || ! array_is_list($value)) {
                throw ValidationException::withMessages(['archive' => 'Bentuk history tidak dikenal; tidak ada data diubah.']);
            }
            $history[$field] = $value;
        }
        if (array_sum(array_map('count', $history)) === 0) {
            throw ValidationException::withMessages(['archive' => 'Tidak ada receipt history inline untuk diarsipkan.']);
        }
        $archive = ['version' => self::VERSION, 'ledger_key' => $key, 'source_ledger_sha256' => $base, 'history' => $history];
        $spool = new MarketplaceReceiptArchiveSpool($archive);
        $digest = $spool->digest;
        $reference = [
            'version' => self::VERSION, 'sha256' => $digest['sha256'], 'bytes' => $digest['bytes'],
            'source_ledger_sha256' => $base,
            'receipts' => count($history[self::FIELDS[0]]), 'deltas' => count($history[self::FIELDS[1]]),
        ];
        $next = $payload;
        foreach (self::FIELDS as $field) {
            // Every value and list position lives unchanged in the immutable archive.
            $next[$field] = [];
        }
        $next['marketplace_receipt_history_archives'] ??= [];
        if (! is_array($next['marketplace_receipt_history_archives']) || ! array_is_list($next['marketplace_receipt_history_archives'])) {
            throw ValidationException::withMessages(['archive' => 'Manifest arsip tidak dikenal; tidak ada data diubah.']);
        }
        $next['marketplace_receipt_history_archives'][] = $reference;
        $document = MarketplaceLedgerDocument::stage($key, $base, $next);

        return ['archive_spool' => $spool, 'reference' => $reference, 'document' => $document,
            'current' => $this->editor->summary($payload), 'proposed' => $document->summary];
    }

    public function save(array $plan): array
    {
        $reference = $plan['reference'];
        $receipt = $this->editor->saveDocument($plan['document'], function () use ($plan, $reference): void {
            $key = $this->archiveKey($reference['sha256']);
            $raw = DB::table('recurring_issue_states')->where('key', $key)->value('payload');
            if ($raw === null) {
                // Bounded immutable chunks participate in the editor's transaction.
                $encoded = $plan['archive_spool']->storageJson();
                DB::table('recurring_issue_states')->insert(['key' => $key, 'payload' => $encoded, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->verify($reference);
        });
        // Also verify on a committed replay/no-op before returning any success.
        $this->verify($reference);

        return [...$receipt, 'archive' => $reference];
    }

    /** Export only a referenced archive for this ledger, not arbitrary state keys. */
    public function referenced(string $key, string $sha): array
    {
        abort_unless($key === 'marketplace-properties' && preg_match('/^[a-f0-9]{64}$/D', $sha), 404);
        $raw = DB::table('recurring_issue_states')->where('key', $key)->value('payload');
        abort_if($raw === null, 404);
        $current = $this->storage->decode($raw);
        $reference = collect($current['marketplace_receipt_history_archives'] ?? [])->firstWhere('sha256', $sha);
        abort_unless(is_array($reference), 404);

        return $this->verify($reference);
    }

    private function verify(array $reference): array
    {
        $raw = DB::table('recurring_issue_states')->useWritePdo()->where('key', $this->archiveKey($reference['sha256']))->value('payload');
        if ($raw === null) {
            throw new RuntimeException('Receipt archive is missing.');
        }
        $payload = $this->storage->decode($raw);
        $digest = $this->editor->summary($payload);
        if (($payload['version'] ?? null) !== self::VERSION || ($payload['ledger_key'] ?? null) !== 'marketplace-properties'
            || ! hash_equals($reference['sha256'], $digest['sha256']) || $reference['bytes'] !== $digest['bytes']
            || ($payload['source_ledger_sha256'] ?? null) !== $reference['source_ledger_sha256']
            || count($payload['history'][self::FIELDS[0]] ?? []) !== $reference['receipts']
            || count($payload['history'][self::FIELDS[1]] ?? []) !== $reference['deltas']) {
            throw new RuntimeException('Receipt archive readback integrity failure.');
        }

        return $payload;
    }

    private function archiveKey(string $sha): string
    {
        return 'marketplace-properties:receipt-archive:'.$sha;
    }
}
