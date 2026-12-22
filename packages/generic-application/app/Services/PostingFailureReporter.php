<?php

namespace App\Services;

use App\Models\BufferAccount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Files a GitHub issue when video generation or Buffer posting fails.
 *
 * These failures are invisible otherwise. "Gagal menyiapkan media — cURL error 28"
 * sat in a Filament panel nobody was looking at, and an automated post that failed
 * left only a `buffer_posts` row with status `failed`. Both mean a day's posting
 * silently did not happen.
 *
 * Production only. A local FFmpeg or S3 misconfiguration is not worth an issue, and
 * a test suite that filed them would be intolerable.
 *
 * Deduplicated, because the failure mode being reported is usually systemic — one
 * unreachable photo host fails every lot in the queue. Without this, a single bad
 * afternoon would open a hundred identical issues.
 */
class PostingFailureReporter
{
    /** Non-quota failures only; quota incidents use durable open-issue lookup. */
    public const DEDUPE_HOURS = 6;

    /**
     * One key for every "the far end is down" failure, so an outage files one
     * issue rather than one per account per status code.
     */
    private const OUTAGE_SIGNATURE = 'upstream unavailable';

    public const KIND_VIDEO = 'video generation';

    public const KIND_POST = 'buffer posting';

    public function __construct(private GitHubIssueCreator $issues) {}

    /**
     * @param  array<string, mixed>  $context
     */
    public function report(string $kind, string $error, array $context = []): ?string
    {
        if (! app()->environment('production')) {
            return null;
        }

        $error = trim($error) === '' ? '(tidak ada pesan error)' : trim($error);
        if (BufferRateLimit::isQuotaError($error)) {
            $account = isset($context['Buffer account']) ? BufferAccount::find($context['Buffer account']) : null;
            if (! $account) {
                Log::warning('PostingFailureReporter: quota scope missing; no guessed incident created');

                return null;
            }
            $ids = app(BufferRateLimit::class)->accountIds($account);
            sort($ids);
            try {
                return Cache::lock('buffer-quota-incident:'.app(BufferRateLimit::class)->scopeKey($account), 360)->block(2, function () use ($ids, $kind, $error, $context) {
                    $existing = $this->issues->findOpenBufferQuotaIssue($ids);
                    if (! $existing['ok']) {
                        Log::warning('PostingFailureReporter: quota issue lookup incomplete; preserved local failure without duplicate POST');

                        return null;
                    }
                    if ($existing['url']) {
                        return $existing['url'];
                    }

                    return $this->issues->create(
                        title: '[Gagal] '.ucfirst($kind).' — '.$this->titleSuffix($error, $context),
                        body: $this->body($kind, $error, $context),
                        labels: ['bug', 'posting-failure', 'AI task'],
                    );
                });
            } catch (\Throwable $exception) {
                Log::warning('PostingFailureReporter: quota incident reconciliation deferred', ['exception' => get_class($exception)]);

                return null;
            }
        }
        // An outage is one incident, not one per account. On 2026-08-15 the
        // account name in this key turned a single bad afternoon at Buffer into
        // five identical 504 issues (#1063, #1064, #1066, #1067, #1068).
        // A revoked token is the opposite: genuinely per-account, and it needs
        // a human, so it must never be swallowed by an outage already reported.
        $outage = $this->isUpstreamOutage($error);
        $cacheKey = 'posting-failure:'.sha1(implode('|', [
            $kind,
            $outage ? self::OUTAGE_SIGNATURE : $this->signature($error),
            $outage ? '' : ($context['Akun'] ?? ''),
        ]));

        // add() is atomic, so two workers failing at once file one issue.
        if (! Cache::add(
            $cacheKey,
            true,
            now()->addHours(self::DEDUPE_HOURS),
        )) {
            Log::info('PostingFailureReporter: suppressed duplicate', [
                'kind' => $kind,
                'error' => $error,
            ]);

            return null;
        }

        return $this->issues->create(
            title: '[Gagal] '.ucfirst($kind).' — '.$this->titleSuffix($error, $context),
            body: $this->body($kind, $error, $context),
            labels: $this->isRevokedToken($error)
                ? ['bug', 'posting-failure', 'needs-reconnect', 'AI task']
                : ['bug', 'posting-failure', 'AI task'],
        );
    }

    /**
     * The far end is unreachable or overloaded — a condition that has nothing
     * to do with which of our accounts happened to ask.
     *
     * A 401 is deliberately excluded even though Buffer emits spurious ones
     * mid-outage: by the time a failure reaches this reporter, BufferService
     * has already retried it, and one that survives needs a human either way.
     */
    private function isUpstreamOutage(string $error): bool
    {
        if ($this->isRevokedToken($error) || BufferRateLimit::isQuotaError($error)) {
            return false;
        }

        return (bool) preg_match(
            '/HTTP (5\d\d|429)|Gateway Time-?out|cURL error (7|28|35|52|56)\b|Operation timed out|Connection (timed out|reset)/i',
            $error,
        );
    }

    private function isRevokedToken(string $error): bool
    {
        return (bool) preg_match('/HTTP 401|UNAUTHENTICATED|Access token is not valid/i', $error);
    }

    /**
     * The part of an error that identifies the failure rather than the attempt.
     *
     * Ids, timestamps and ports differ every time the same problem happens, so they
     * are stripped before the signature is taken — otherwise nothing would ever
     * deduplicate.
     */
    private function signature(string $error): string
    {
        $normalised = preg_replace('/\d+/', 'N', mb_strtolower($error)) ?? $error;

        return mb_substr(trim($normalised), 0, 160);
    }

    private function titleSuffix(string $error, array $context): string
    {
        $account = $context['Akun'] ?? null;
        $short = mb_strimwidth(preg_replace('/\s+/', ' ', $error) ?? $error, 0, 90, '…');

        return $account ? "{$account}: {$short}" : $short;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function body(string $kind, string $error, array $context): string
    {
        $rows = '';

        foreach ($context as $label => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            if (is_array($value)) {
                $value = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }

            $rows .= '| '.$label.' | '.str_replace('|', '\\|', (string) $value)." |\n";
        }

        $scope = $this->scopeNote($error);

        return <<<MARKDOWN
        **{$kind}** gagal di production.

        ## Error

        ```
        {$error}
        ```

        ## Detail

        | | |
        |---|---|
        {$rows}
        ---

        {$scope}

        Dibuat otomatis oleh `PostingFailureReporter`. Kegagalan yang sama tidak
        akan membuat issue baru selama {$this->dedupeWindow($error)}, supaya satu masalah
        sistemik tidak membanjiri issue tracker.
        MARKDOWN;
    }

    /**
     * What this issue actually covers — the difference between "wait it out"
     * and "go reconnect an account".
     */
    private function scopeNote(string $error): string
    {
        if ($this->isRevokedToken($error)) {
            return 'Token akun ini ditolak Buffer setelah percobaan ulang, jadi kemungkinan '
                .'besar memang sudah dicabut. Perlu tindakan manual: sambungkan ulang akun '
                .'ini di Buffer, lalu perbarui Personal Key-nya di panel.';
        }

        if (BufferRateLimit::isQuotaError($error)) {
            return 'Ini batas request API Buffer, bukan gangguan global semua akun. '
                .'Simpan window dan Retry-After lengkap. Request/slot untuk organisasi Buffer terkait '
                .'dijeda sampai reset terverifikasi; jika metadata hilang, tetap hold tanpa menebak tanggal. '
                .'Gunakan satu incident terbuka untuk scope yang sama, bukan issue baru tiap enam jam. '
                .'Jeda lewat atau query metadata berhasil bukan bukti posting berhasil; pertahankan issue '
                .'sampai hasil posting langsung diverifikasi.';
        }

        if ($this->isUpstreamOutage($error)) {
            return 'Ini kegagalan sisi Buffer, bukan satu akun tertentu. Satu issue ini '
                .'mewakili semua akun yang kena dalam jendela yang sama — cek dashboard '
                .'Buffer posting untuk daftar slot yang gagal.';
        }

        return '';
    }

    private function dedupeWindow(string $error): string
    {
        return BufferRateLimit::isQuotaError($error) ? 'selama incident kuota terkait masih terbuka (bukan hanya 6 jam)' : self::DEDUPE_HOURS.' jam';
    }
}
