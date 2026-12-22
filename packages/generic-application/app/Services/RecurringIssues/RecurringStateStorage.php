<?php

namespace App\Services\RecurringIssues;

use Illuminate\Support\Facades\DB;
use RuntimeException;
/** Immutable bounded writes; the existing state row is the atomic publication pointer. */
class RecurringStateStorage
{
    use \App\RuntimeConfig\Generated\C_de9b12ffab746206e6b69cfe;
    public const VERSION = 'recurring-state-gzip-chunks-v1';
    public const MARKER = '__recurring_state_storage';
    public const INLINE_BYTES = 262144;
    public const CHUNK_BYTES = 65536;
    public function encode(array $payload): string
    {
        if (array_key_exists(self::MARKER, $payload)) {
            throw new RuntimeException('Reserved state storage key.');
        }
        $stream = tmpfile();
        if ($stream === false) {
            throw new RuntimeException('Cannot stage state storage.');
        }
        try {
            app(MarketplaceLedgerEditor::class)->writeJson($payload, function (string $token) use ($stream): void {
                for ($offset = 0; $offset < strlen($token);) {
                    $written = fwrite($stream, substr($token, $offset, self::CHUNK_BYTES));
                    if (!$written) {
                        throw new RuntimeException('Incomplete state spool.');
                    }
                    $offset += $written;
                }
            });
            return $this->encodeStream($stream);
        } finally {
            fclose($stream);
        }
    }
    /** The caller retains ownership of this request-local stream. */
    public function encodeStream(mixed $stream): string
    {
        $size = fstat($stream)['size'];
        if ($size > self::MAX_BYTES) {
            throw new RuntimeException('State exceeds bounded storage size.');
        }
        rewind($stream);
        if ($size <= self::INLINE_BYTES || !config('recurring_issues.chunk_storage_writes', false)) {
            return stream_get_contents($stream);
        }
        $hash = hash_init('sha256');
        $chunks = [];
        $bytes = 0;
        while (!feof($stream)) {
            $raw = fread($stream, self::CHUNK_BYTES);
            if ($raw === false) {
                throw new RuntimeException('Cannot read complete state spool.');
            }
            if ($raw === '') {
                break;
            }
            $bytes += strlen($raw);
            hash_update($hash, $raw);
            $key = hash('sha256', $raw);
            $data = base64_encode(gzencode($raw, 6));
            // Never overwrite chunks: old/current/recovery versions can share them.
            // Each binding is < 88 KiB even for incompressible synthetic data.
            DB::table('recurring_issue_state_chunks')->insertOrIgnore(['sha256' => $key, 'data' => $data]);
            $saved = DB::table('recurring_issue_state_chunks')->useWritePdo()->where('sha256', $key)->value('data');
            // Compression bytes may differ across supported zlib releases.
            // Identity is the exact raw value, not one encoder's representation.
            if ($this->chunk($saved, $key, strlen($raw)) !== $raw) {
                throw new RuntimeException('State chunk persistence integrity failure.');
            }
            $chunks[] = $key;
        }
        if ($bytes !== $size) {
            throw new RuntimeException('Incomplete state storage.');
        }
        return json_encode([self::MARKER => self::VERSION, 'bytes' => $bytes, 'sha256' => hash_final($hash), 'chunks' => $chunks], JSON_THROW_ON_ERROR);
    }
    /** Convert a legacy snapshot without another large SQL JSON copy/binding. */
    public function snapshot(string $stored): string
    {
        if (strlen($stored) <= self::INLINE_BYTES) {
            return $stored;
        }
        $stream = tmpfile();
        if ($stream === false) {
            throw new RuntimeException('Cannot stage recovery snapshot.');
        }
        try {
            for ($offset = 0; $offset < strlen($stored); $offset += self::CHUNK_BYTES) {
                $part = substr($stored, $offset, self::CHUNK_BYTES);
                if (fwrite($stream, $part) !== strlen($part)) {
                    throw new RuntimeException('Incomplete recovery spool.');
                }
            }
            return $this->encodeStream($stream);
        } finally {
            fclose($stream);
        }
    }
    public function decode(?string $stored): ?array
    {
        if ($stored === null) {
            return null;
        }
        $value = json_decode($stored, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($value)) {
            throw new RuntimeException('Invalid state payload.');
        }
        if (!array_key_exists(self::MARKER, $value)) {
            return $value;
        }
        if ($value[self::MARKER] !== self::VERSION || count($value) !== 4 || !is_int($value['bytes'] ?? null) || $value['bytes'] <= self::INLINE_BYTES || $value['bytes'] > self::MAX_BYTES || !is_string($value['sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $value['sha256']) || !is_array($value['chunks'] ?? null) || !array_is_list($value['chunks']) || count($value['chunks']) !== (int) ceil($value['bytes'] / self::CHUNK_BYTES)) {
            throw new RuntimeException('Invalid state storage manifest.');
        }
        foreach ($value['chunks'] as $key) {
            if (!is_string($key) || !preg_match('/^[a-f0-9]{64}$/D', $key)) {
                throw new RuntimeException('Invalid state chunk identity.');
            }
        }
        $json = '';
        // Read bounded batches rather than one remote DB round trip per chunk.
        // Reassemble in manifest order, including duplicate chunks, and keep all
        // existing per-chunk and whole-document integrity checks.
        foreach (array_chunk($value['chunks'], 100, true) as $batch) {
            $data = DB::table('recurring_issue_state_chunks')->whereIn('sha256', array_values(array_unique($batch)))->pluck('data', 'sha256');
            foreach ($batch as $index => $key) {
                $expected = min(self::CHUNK_BYTES, $value['bytes'] - $index * self::CHUNK_BYTES);
                $json .= $this->chunk($data[$key] ?? null, $key, $expected);
            }
        }
        if (strlen($json) !== $value['bytes'] || !hash_equals($value['sha256'], hash('sha256', $json))) {
            throw new RuntimeException('State document integrity failure.');
        }
        $payload = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($payload) || array_key_exists(self::MARKER, $payload)) {
            throw new RuntimeException('Invalid reconstructed state.');
        }
        return $payload;
    }
    private function chunk(mixed $data, string $key, int $expected): string
    {
        $compressed = is_string($data) && strlen($data) <= 88000 ? base64_decode($data, true) : false;
        $raw = $compressed === false ? false : @gzdecode($compressed, self::CHUNK_BYTES + 1);
        if (!is_string($raw) || strlen($raw) !== $expected || !hash_equals($key, hash('sha256', $raw))) {
            throw new RuntimeException('Missing or corrupt state chunk.');
        }
        return $raw;
    }
}
