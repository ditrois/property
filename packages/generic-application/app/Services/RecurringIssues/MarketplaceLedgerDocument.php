<?php

namespace App\Services\RecurringIssues;

use Illuminate\Http\UploadedFile;
use RuntimeException;
/** Request-local spool: no decoded proposal survives alongside the current ledger. */
final class MarketplaceLedgerDocument
{
    use \App\RuntimeConfig\Generated\C_42d80757ea0d288e69197028;
    private function __construct(public readonly string $key, public readonly string $baseVersion, public readonly string $fileHash, public readonly array $summary, public readonly string $semanticHash, private mixed $stream)
    {
    }
    public static function fromUpload(UploadedFile $file, string $key): self
    {
        $raw = $file->getContent();
        $fileHash = hash('sha256', $raw);
        $json = str_starts_with($raw, "\x1f\x8b") ? @gzdecode($raw, self::MAX_BYTES + 1) : $raw;
        unset($raw);
        if (!is_string($json) || strlen($json) > self::MAX_BYTES) {
            throw new RuntimeException('Invalid or oversized ledger document.');
        }
        $document = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        unset($json);
        if (!is_array($document) || ($document['schema'] ?? null) !== 'marketplace-ledger-edit-v1' || ($document['ledger_key'] ?? null) !== $key || !is_string($document['base_ledger_sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $document['base_ledger_sha256']) || !is_array($document['payload'] ?? null)) {
            throw new RuntimeException('Invalid ledger schema.');
        }
        return self::stage($key, $document['base_ledger_sha256'], $document['payload'], $fileHash);
    }
    public static function stage(string $key, string $baseVersion, array $payload, string $fileHash = ''): self
    {
        abort_unless(in_array($key, MarketplaceLedgerEditor::KEYS, true), 422);
        app(RecurringNodePlanner::class)->validateLedger($payload);
        $references = $payload['marketplace_receipt_history_archives'] ?? [];
        if (!is_array($references) || !array_is_list($references)) {
            throw new RuntimeException('Invalid receipt archive manifest.');
        }
        foreach ($references as $reference) {
            if (!is_array($reference) || ($reference['version'] ?? null) !== MarketplaceReceiptArchive::VERSION || !is_string($reference['sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $reference['sha256']) || !is_string($reference['source_ledger_sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $reference['source_ledger_sha256']) || !is_int($reference['bytes'] ?? null) || $reference['bytes'] < 1 || $reference['bytes'] > RecurringStateStorage::MAX_BYTES || !is_int($reference['receipts'] ?? null) || $reference['receipts'] < 0 || !is_int($reference['deltas'] ?? null) || $reference['deltas'] < 0) {
                throw new RuntimeException('Invalid receipt archive reference.');
            }
        }
        $editor = app(MarketplaceLedgerEditor::class);
        $stream = tmpfile();
        // PHP removes this private OS temporary file at request end.
        if ($stream === false) {
            throw new RuntimeException('Cannot stage the ledger safely.');
        }
        try {
            $bytes = 0;
            $digest = $editor->writeJson($payload, function (string $token) use ($stream, &$bytes): void {
                $bytes += strlen($token);
                if ($bytes > self::MAX_BYTES) {
                    throw new RuntimeException('Oversized ledger payload.');
                }
                for ($offset = 0, $length = strlen($token); $offset < $length;) {
                    $written = fwrite($stream, substr($token, $offset, 1048576));
                    if (!$written) {
                        throw new RuntimeException('Cannot stage the complete ledger.');
                    }
                    $offset += $written;
                }
            });
            $summary = $editor->summary($payload, $digest);
            $semanticHash = $editor->semanticHash($payload);
            return new self($key, $baseVersion, $fileHash, $summary, $semanticHash, $stream);
        } catch (\Throwable $error) {
            fclose($stream);
            throw $error;
        }
    }
    public function json(): string
    {
        rewind($this->stream);
        $json = stream_get_contents($this->stream);
        if ($json === false || !hash_equals($this->summary['sha256'], hash('sha256', $json))) {
            throw new RuntimeException('Staged ledger integrity check failed.');
        }
        return $json;
    }
    public function storageJson(): string
    {
        return app(RecurringStateStorage::class)->encodeStream($this->stream);
    }
    public function __destruct()
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
    }
}
