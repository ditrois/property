<?php

namespace App\Services\RecurringIssues;

use RuntimeException;

/** Request-local private spool: do not retain a second large decoded history during Save. */
class MarketplaceReceiptArchiveSpool
{
    private mixed $stream;

    public readonly array $digest;

    public function __construct(array $payload)
    {
        $this->stream = tmpfile();
        if ($this->stream === false) {
            throw new RuntimeException('Cannot stage receipt archive.');
        }
        try {
            $this->digest = app(MarketplaceLedgerEditor::class)->writeJson($payload, function (string $token): void {
                for ($offset = 0; $offset < strlen($token);) {
                    $written = fwrite($this->stream, substr($token, $offset, RecurringStateStorage::CHUNK_BYTES));
                    if (! $written) {
                        throw new RuntimeException('Incomplete receipt archive spool.');
                    }
                    $offset += $written;
                }
            });
        } catch (\Throwable $error) {
            fclose($this->stream);
            $this->stream = null;
            throw $error;
        }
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
