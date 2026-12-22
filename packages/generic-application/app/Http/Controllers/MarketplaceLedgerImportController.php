<?php

namespace App\Http\Controllers;

use App\Services\RecurringIssues\MarketplaceLedgerDocument;
use App\Services\RecurringIssues\MarketplaceLedgerEditor;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Two multipart requests; only bounded summaries survive document validation. */
class MarketplaceLedgerImportController extends Controller
{
    public function show(Request $request, MarketplaceLedgerEditor $editor)
    {
        $key = $this->key($request);

        return $this->page(['key' => $key, 'current' => $editor->currentSummary($key)]);
    }

    public function preview(Request $request, MarketplaceLedgerEditor $editor)
    {
        $key = $this->key($request);
        try {
            $document = $this->document($request, $key);
            $current = $editor->currentSummary($key);
            if (! hash_equals($current['sha256'], $document->baseVersion)) {
                throw ValidationException::withMessages(['ledger_file' => 'Base file sudah stale. Unduh ledger terbaru dan rebase dahulu.']);
            }
            if (! hash_equals($current['receipt_archive_refs_sha256'], $document->summary['receipt_archive_refs_sha256'])) {
                throw ValidationException::withMessages(['ledger_file' => 'Referensi arsip history wajib dipertahankan identik; jangan hilangkan atau ubah manifest.']);
            }
            $ticket = Crypt::encryptString(json_encode([
                'user_id' => (string) $request->user()->getAuthIdentifier(),
                'ledger' => $key, 'file_sha256' => $document->fileHash,
                'expires_at' => now()->addMinutes(20)->timestamp,
            ], JSON_THROW_ON_ERROR));

            return $this->page([
                'key' => $key, 'current' => $current, 'proposed' => $document->summary,
                'fileHash' => $document->fileHash, 'ticket' => $ticket,
            ]);
        } catch (ValidationException $error) {
            return $this->invalid($request, $editor, $key, $error);
        }
    }

    public function store(Request $request, MarketplaceLedgerEditor $editor)
    {
        $key = $this->key($request);
        try {
            $request->validate(['ticket' => ['required', 'string', 'max:4096'], 'confirm' => ['accepted']]);
            $document = $this->document($request, $key);
            try {
                $ticket = json_decode(Crypt::decryptString($request->string('ticket')->toString()), true, flags: JSON_THROW_ON_ERROR);
                $valid = ($ticket['user_id'] ?? null) === (string) $request->user()->getAuthIdentifier()
                    && ($ticket['ledger'] ?? null) === $key
                    && ($ticket['expires_at'] ?? 0) > now()->timestamp
                    && is_string($ticket['file_sha256'] ?? null)
                    && hash_equals($ticket['file_sha256'], $document->fileHash);
            } catch (\Throwable) {
                $valid = false;
            }
            if (! $valid) {
                throw ValidationException::withMessages(['ledger_file' => 'Preview kedaluwarsa/berbeda. Preview ulang file yang sama sebelum Save.']);
            }
            $receipt = $editor->saveDocument($document);
        } catch (ValidationException $error) {
            return $this->invalid($request, $editor, $key, $error);
        } catch (HttpExceptionInterface $error) {
            throw $error;
        } catch (\Throwable $error) {
            $incident = (string) Str::uuid();
            // QueryException messages/bindings may contain the entire private ledger.
            // Never pass the exception, SQL, upload or payload to the logger.
            Log::error('Marketplace ledger save unconfirmed', [
                'incident' => $incident, 'ledger' => $key, 'exception_class' => $error::class,
                ...$this->databaseFailureCodes($error),
            ]);
            $message = 'Save belum terkonfirmasi (referensi '.$incident.'). Jangan retry otomatis atau update Sheet. Unduh snapshot terbaru dan cocokkan seluruh payload dahulu.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message, 'incident' => $incident], 503)->header('Cache-Control', 'private, no-store');
            }

            return $this->page(['key' => $key, 'current' => null, 'errors' => $this->errors(['ledger_file' => [$message]])], 503);
        }

        if ($request->expectsJson()) {
            return response()->json(['receipt' => $receipt])->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('marketplace-ledger-import', ['ledger' => $key], 303)
            ->with('ledger_save_receipt', $receipt);
    }

    /** Allowlisted codes only: messages, SQL, bindings and driver text are private. */
    private function databaseFailureCodes(\Throwable $error): array
    {
        if (! $error instanceof \PDOException) {
            return [];
        }
        $driver = $error instanceof QueryException ? $error->getPrevious() : $error;
        $info = $driver instanceof \PDOException ? $driver->errorInfo : null;
        $state = $info[0] ?? $error->getCode();
        $code = $info[1] ?? null;
        $result = [
            'db_sqlstate' => is_string($state) && preg_match('/^[A-Z0-9]{5}$/D', $state) ? $state : null,
            'db_driver_code' => is_int($code) && $code >= 0 && $code <= 99999 ? $code : null,
        ];
        if ($error instanceof QueryException) {
            preg_match('/^\s*(select|insert|update|delete)\b/i', $error->getSql(), $match);
            $result['db_operation'] = isset($match[1]) ? strtolower($match[1]) : null;
        }

        return $result;
    }

    private function key(Request $request): string
    {
        abort_unless($request->user()?->role === 'Admin', 403);

        return $request->validate(['ledger' => ['required', Rule::in(MarketplaceLedgerEditor::KEYS)]])['ledger'];
    }

    private function document(Request $request, string $key): MarketplaceLedgerDocument
    {
        $request->validate(['ledger_file' => ['required', 'file', 'max:25600']]);
        try {
            return MarketplaceLedgerDocument::fromUpload($request->file('ledger_file'), $key);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['ledger_file' => 'File JSON/schema/assignment tidak valid; ledger lama tidak diubah.']);
        }
    }

    private function invalid(Request $request, MarketplaceLedgerEditor $editor, string $key, ValidationException $error)
    {
        if ($request->expectsJson()) {
            throw $error;
        }

        // The preview URL is POST-only. Never redirect back there (or to /).
        // Discard the ticket and render a fresh, explicit preview action in-place.
        return $this->page(['key' => $key, 'current' => $editor->currentSummary($key), 'errors' => $this->errors($error->errors())], 422);
    }

    private function errors(array $errors): ViewErrorBag
    {
        return (new ViewErrorBag)->put('default', new MessageBag($errors));
    }

    private function page(array $data, int $status = 200)
    {
        return response()->view('marketplace-ledger-import', $data, $status)->withHeaders([
            'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
