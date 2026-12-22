<?php

namespace App\Http\Controllers;

use App\Services\RecurringIssues\MarketplaceLedgerEditor;
use App\Services\RecurringIssues\MarketplaceReceiptArchive;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class MarketplaceReceiptArchiveController extends Controller
{
    public function preview(Request $request, MarketplaceReceiptArchive $archives, MarketplaceLedgerEditor $editor)
    {
        $key = $this->key($request);
        $base = $request->validate(['base_sha256' => ['required', 'regex:/^[a-f0-9]{64}$/D']])['base_sha256'];
        try {
            $plan = $archives->plan($key, $base);
            $ticket = Crypt::encryptString(json_encode(['purpose' => MarketplaceReceiptArchive::VERSION,
                'user_id' => (string) $request->user()->getAuthIdentifier(), 'ledger' => $key, 'base_sha256' => $base,
                'archive_sha256' => $plan['reference']['sha256'], 'expires_at' => now()->addMinutes(20)->timestamp], JSON_THROW_ON_ERROR));

            return $this->page(['key' => $key, 'current' => $plan['current'], 'archiveProposed' => $plan['proposed'],
                'archiveReference' => $plan['reference'], 'archiveTicket' => $ticket]);
        } catch (ValidationException $error) {
            return $this->invalid($editor, $key, $error);
        }
    }

    public function store(Request $request, MarketplaceReceiptArchive $archives, MarketplaceLedgerEditor $editor)
    {
        $key = $this->key($request);
        try {
            $request->validate(['ticket' => ['required', 'string', 'max:4096'], 'confirm' => ['accepted']]);
            try {
                $ticket = json_decode(Crypt::decryptString($request->string('ticket')->toString()), true, flags: JSON_THROW_ON_ERROR);
                $valid = ($ticket['purpose'] ?? null) === MarketplaceReceiptArchive::VERSION
                    && ($ticket['user_id'] ?? null) === (string) $request->user()->getAuthIdentifier()
                    && ($ticket['ledger'] ?? null) === $key && ($ticket['expires_at'] ?? 0) > now()->timestamp
                    && preg_match('/^[a-f0-9]{64}$/D', $ticket['base_sha256'] ?? '')
                    && preg_match('/^[a-f0-9]{64}$/D', $ticket['archive_sha256'] ?? '');
            } catch (\Throwable) {
                $valid = false;
            }
            if (! $valid) {
                throw ValidationException::withMessages(['archive' => 'Preview arsip kedaluwarsa/berbeda; preview ulang.']);
            }
            $plan = $archives->plan($key, $ticket['base_sha256']);
            if (! hash_equals($ticket['archive_sha256'], $plan['reference']['sha256'])) {
                throw ValidationException::withMessages(['archive' => 'History berubah; preview ulang.']);
            }
            $receipt = $archives->save($plan);
        } catch (ValidationException $error) {
            return $this->invalid($editor, $key, $error);
        } catch (HttpExceptionInterface $error) {
            throw $error;
        } catch (\Throwable $error) {
            $incident = (string) Str::uuid();
            Log::error('Marketplace receipt archive unconfirmed', ['incident' => $incident, 'ledger' => $key, 'exception_class' => $error::class]);

            return $this->page(['key' => $key, 'current' => null, 'errors' => $this->errors(['archive' => ['Arsip/Save belum terkonfirmasi ('.$incident.'). Jangan retry; ekspor ledger dan arsip untuk readback dahulu.']])], 503);
        }

        return redirect()->route('marketplace-ledger-import', ['ledger' => $key], 303)->with('ledger_save_receipt', $receipt);
    }

    public function download(Request $request, MarketplaceReceiptArchive $archives)
    {
        $key = $this->key($request);
        $sha = $request->validate(['archive' => ['required', 'regex:/^[a-f0-9]{64}$/D']])['archive'];
        $payload = $archives->referenced($key, $sha);

        return response()->streamDownload(fn () => print (json_encode(['schema' => 'marketplace-receipt-archive-readonly-v1',
            'read_only' => true, 'archive_sha256' => $sha, 'generated_at' => now()->toIso8601String(), 'payload' => $payload], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
            'marketplace-receipts-'.$sha.'.json', ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
    }

    private function key(Request $request): string
    {
        abort_unless($request->user()?->role === 'Admin', 403);
        abort_unless($request->input('ledger') === 'marketplace-properties', 422);

        return 'marketplace-properties';
    }

    private function invalid(MarketplaceLedgerEditor $editor, string $key, ValidationException $error)
    {
        return $this->page(['key' => $key, 'current' => $editor->currentSummary($key), 'errors' => $this->errors($error->errors())], 422);
    }

    private function errors(array $errors): ViewErrorBag
    {
        return (new ViewErrorBag)->put('default', new MessageBag($errors));
    }

    private function page(array $data, int $status = 200)
    {
        return response()->view('marketplace-ledger-import', $data, $status)->withHeaders(['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
