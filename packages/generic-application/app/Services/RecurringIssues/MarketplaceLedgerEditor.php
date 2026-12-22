<?php

namespace App\Services\RecurringIssues;

use App\Services\FbMarketplaceWorkflow;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Payloads stay server-side; summaries, not ledger JSON, belong in the page. */
class MarketplaceLedgerEditor
{
    public const VERSION = 'marketplace-ledger-file-editor-v2';

    public const KEYS = ['marketplace-properties', 'marketplace-lelang'];

    public const INLINE_BYTES = 262_144;

    public function hash(array $payload): string
    {
        return $this->digest($payload)['sha256'];
    }

    public function summary(array $payload, ?array $digest = null): array
    {
        $digest ??= $this->digest($payload);

        return [
            'sha256' => $digest['sha256'],
            'bytes' => $digest['bytes'],
            'assignments' => count($payload['assignments'] ?? []),
            'assignments_sha256' => $this->hash($payload['assignments'] ?? []),
            'under_review' => count(array_filter($payload['assignments'] ?? [], fn ($a) => ($a['approval_status'] ?? null) === 'under_review')),
            'sheet_rows' => $payload['marketplace_sheet_reconciliation']['sheet_rows'] ?? null,
            'receipt_history_count' => count($payload['marketplace_sheet_reconciliation_history'] ?? []),
            'receipt_delta_history_count' => count($payload['marketplace_sheet_reconciliation_delta_history'] ?? []),
            'receipt_history_archives' => $this->archiveReferences($payload),
            'receipt_archive_refs_sha256' => $this->semanticHash($payload['marketplace_receipt_history_archives'] ?? []),
            'profiles' => array_map(fn ($p) => [
                'account' => $p['account'] ?? null, 'complete' => $p['complete'] ?? false,
                'verified_at' => $p['verified_at'] ?? null,
                'offers' => count($p['offers'] ?? []),
                'observations' => count($p['audit_observations'] ?? []),
                'planning_holds' => count($p['planning_holds'] ?? []),
            ], $payload['marketplace_inventory']['profiles'] ?? []),
        ];
    }

    /** Bounded, allowlisted metadata only; never hydrate private archived records. */
    private function archiveReferences(array $payload): array
    {
        $references = $payload['marketplace_receipt_history_archives'] ?? [];
        if (! is_array($references)) {
            return [];
        }

        return array_slice(array_values(array_map(fn ($ref) => array_intersect_key($ref, array_flip([
            'version', 'sha256', 'bytes', 'source_ledger_sha256', 'receipts', 'deltas',
        ])), array_filter($references, fn ($ref) => is_array($ref)
            && ($ref['version'] ?? null) === MarketplaceReceiptArchive::VERSION
            && is_string($ref['sha256'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $ref['sha256'])
            && is_string($ref['source_ledger_sha256'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $ref['source_ledger_sha256'])
            && is_int($ref['bytes'] ?? null) && $ref['bytes'] > 0 && $ref['bytes'] <= RecurringStateStorage::MAX_BYTES
            && is_int($ref['receipts'] ?? null) && $ref['receipts'] >= 0
            && is_int($ref['deltas'] ?? null) && $ref['deltas'] >= 0))), -100);
    }

    /** Stable value digest: object-key order may change in MySQL JSON; list order may not. */
    public function semanticHash(array $payload): string
    {
        return $this->digest($payload, true)['sha256'];
    }

    public function writeJson(array $payload, callable $write): array
    {
        return $this->digest($payload, false, $write);
    }

    /** Same bytes as json_encode, without another whole-document allocation. */
    private function digest(array $payload, bool $sortObjects = false, ?callable $consumer = null): array
    {
        $hash = hash_init('sha256');
        $bytes = 0;
        $write = function (string $token) use ($hash, &$bytes, $consumer): void {
            hash_update($hash, $token);
            $bytes += strlen($token);
            if ($consumer !== null) {
                $consumer($token);
            }
        };
        $walk = function (mixed $value) use (&$walk, $write, $sortObjects): void {
            if (! is_array($value)) {
                $write(json_encode($value, JSON_THROW_ON_ERROR));

                return;
            }
            $list = array_is_list($value);
            $write($list ? '[' : '{');
            $keys = array_keys($value);
            if (! $list && $sortObjects) {
                sort($keys, SORT_STRING);
            }
            foreach ($keys as $index => $key) {
                if ($index !== 0) {
                    $write(',');
                }
                if (! $list) {
                    $write(json_encode((string) $key, JSON_THROW_ON_ERROR).':');
                }
                $walk($value[$key]);
            }
            $write($list ? ']' : '}');
        };
        $walk($payload);
        unset($walk);

        return ['sha256' => hash_final($hash), 'bytes' => $bytes];
    }

    public function currentSummary(string $key): array
    {
        abort_unless(in_array($key, self::KEYS, true), 422);
        $raw = DB::table('recurring_issue_states')->where('key', $key)->value('payload');
        abort_if($raw === null, 404);

        return $this->rawSummary($raw);
    }

    private function rawSummary(string $raw): array
    {
        $payload = app(RecurringStateStorage::class)->decode($raw);

        return [...$this->summary($payload), 'semantic_sha256' => $this->semanticHash($payload)];
    }

    /** Small legacy editor compatibility. Large HTTP imports use the request-local spool. */
    public function save(string $key, string $baseVersion, array $payload): array
    {
        return $this->saveDocument(MarketplaceLedgerDocument::stage($key, $baseVersion, $payload));
    }

    public function saveDocument(MarketplaceLedgerDocument $document, ?\Closure $beforeWrite = null): array
    {
        $key = $document->key;
        $lock = Cache::lock('recurring-ledger:'.$key, 600);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['ledger_file' => 'Planner sedang berjalan; muat ulang dan rebase sebelum mencoba lagi.']);
        }
        $failure = null;
        try {
            return DB::transaction(function () use ($key, $document, $beforeWrite, &$failure) {
                try {
                    app(FbMarketplaceWorkflow::class)->assertLegacyWritable($key);
                    // Raw JSON avoids Eloquent repeatedly decoding both old/new casts for
                    // dirty checking, recovery snapshots and updateOrCreate hydration.
                    $state = DB::table('recurring_issue_states')->where('key', $key)->lockForUpdate()->first(['id', 'payload']);
                    abort_if($state === null, 404);
                    $current = $this->rawSummary($state->payload);
                    $backupKey = $key.':manual-backup:'.$document->baseVersion;
                    if (! hash_equals($current['sha256'], $document->baseVersion)) {
                        $backup = DB::table('recurring_issue_states')->where('key', $backupKey)->value('payload');
                        if (hash_equals($current['semantic_sha256'], $document->semanticHash)
                            && $backup !== null && hash_equals($this->rawSummary($backup)['sha256'], $document->baseVersion)) {
                            return $this->receipt('already_saved', $document, $current);
                        }
                        throw ValidationException::withMessages(['ledger_file' => 'Ledger berubah. Unduh ulang dan rebase; tidak ada progres yang ditimpa.']);
                    }
                    if (hash_equals($current['semantic_sha256'], $document->semanticHash)) {
                        return $this->receipt('unchanged', $document, $current);
                    }
                    if ($beforeWrite === null && ! hash_equals($current['receipt_archive_refs_sha256'], $document->summary['receipt_archive_refs_sha256'])) {
                        throw ValidationException::withMessages(['ledger_file' => 'Referensi arsip history wajib dipertahankan identik. Gunakan alur arsip resmi untuk menambah arsip.']);
                    }
                    // Trusted server-side archival only. The immutable archive and
                    // main pointer publish/rollback in this same locked transaction.
                    if ($beforeWrite !== null) {
                        $beforeWrite();
                    }
                    // Immutable versioned recovery, in the same transaction as the edit.
                    $time = now();
                    $snapshot = config('recurring_issues.chunk_storage_writes', false)
                        ? app(RecurringStateStorage::class)->snapshot($state->payload) : null;
                    unset($state->payload);
                    $backup = DB::table('recurring_issue_states')->where('key', $backupKey)->value('payload');
                    if ($backup === null) {
                        $this->copySnapshot($state->id, $snapshot, $backupKey, $time);
                    } elseif (! hash_equals($this->rawSummary($backup)['sha256'], $document->baseVersion)) {
                        throw new RuntimeException('Recovery snapshot integrity check failed.');
                    }
                    unset($backup);
                    $previous = DB::table('recurring_issue_states')->where('key', $key.':before-manual-edit');
                    if ($previous->exists()) {
                        $sourceId = (int) $state->id;
                        $previous->update(['payload' => $snapshot ?? DB::raw('(SELECT payload FROM (SELECT payload FROM recurring_issue_states WHERE id = '.$sourceId.' LIMIT 1) AS ledger_snapshot)'), 'updated_at' => $time]);
                    } else {
                        $this->copySnapshot($state->id, $snapshot, $key.':before-manual-edit', $time);
                    }
                    DB::table('recurring_issue_states')->where('id', $state->id)->update(['payload' => $document->storageJson(), 'updated_at' => $time]);
                    $saved = $this->currentSummary($key);
                    if (! hash_equals($saved['semantic_sha256'], $document->semanticHash)) {
                        throw new RuntimeException('Ledger readback integrity check failed.');
                    }

                    return $this->receipt('saved', $document, $saved);
                } catch (\Throwable $error) {
                    // A disconnected PDO can also fail during rollback. Preserve
                    // the original write error for the redacted incident logger.
                    $failure = $error;
                    throw $error;
                }
            });
        } catch (\Throwable $error) {
            $failure ??= $error;
            throw $failure;
        } finally {
            try {
                $lock->release();
            } catch (\Throwable $releaseError) {
                if ($failure === null) {
                    throw $releaseError;
                }
            }
        }
    }

    /** Only a small manifest is copied; its immutable chunks retain all history. */
    private function copySnapshot(int $sourceId, ?string $snapshot, string $key, mixed $time): void
    {
        $copied = $snapshot !== null
            ? DB::table('recurring_issue_states')->insert(['key' => $key, 'payload' => $snapshot, 'created_at' => $time, 'updated_at' => $time])
            : DB::table('recurring_issue_states')->insertUsing(['key', 'payload', 'created_at', 'updated_at'],
                DB::table('recurring_issue_states')->where('id', $sourceId)->selectRaw('?, payload, ?, ?', [$key, $time, $time]));
        if (! $copied) {
            throw new RuntimeException('Recovery snapshot copy failed.');
        }
    }

    private function receipt(string $status, MarketplaceLedgerDocument $document, array $saved): array
    {
        return ['status' => $status, 'ledger' => $document->key, 'base_sha256' => $document->baseVersion,
            'file_sha256' => $document->fileHash,
            'proposal_sha256' => $document->summary['sha256'], 'saved_sha256' => $saved['sha256'],
            'saved_semantic_sha256' => $saved['semantic_sha256'], 'assignments' => $saved['assignments'],
            'under_review' => $saved['under_review'], 'sheet_rows' => $saved['sheet_rows'],
            'verified_at' => now()->toIso8601String()];
    }
}
