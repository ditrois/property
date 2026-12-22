<?php

namespace App\Services\IssueCompletion;

use App\Models\IssueCompletionCheck;
use App\Models\RecurringIssueState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class CompletionReportGuard
{
    public const STATE_KEY = 'issue-completion-guard';

    private array $trusted = [];

    public function __construct(private CompletionGitHubClient $github) {}

    public function run(bool $dryRun = false): array
    {
        if (! config('recurring_issues.enabled') || ! config('recurring_issues.completion_reports_enabled', true)) {
            return ['status' => 'disabled', 'api_calls' => 0];
        }
        $lock = $dryRun ? null : Cache::lock(self::STATE_KEY, 1800);
        if ($lock && ! $lock->get()) {
            return ['status' => 'locked', 'api_calls' => 0];
        }
        $now = CarbonImmutable::now('UTC');
        $this->github->begin();
        $this->trusted = [];
        $state = null;
        $summary = ['status' => 'success', 'discovered' => 0, 'verified' => 0, 'reopened' => 0, 'stale' => 0, 'would_reopen' => 0, 'failed' => 0];
        try {
            $state = RecurringIssueState::where('key', self::STATE_KEY)->first();
            // First enabled tick is activation, not a backfill of closed team issues.
            $payload = $state?->payload ?? ['starts_at' => $now->toIso8601String(), 'scan_since' => $now->toIso8601String()];
            if (! $dryRun && ! $state) {
                $state = RecurringIssueState::create(['key' => self::STATE_KEY, 'payload' => $payload]);
            }
            $startsAt = $this->date($payload['starts_at'] ?? null);
            $since = $this->date($payload['scan_since'] ?? null)->subMinutes(2)->max($startsAt);
            $candidates = [];
            // Finish every page before advancing the durable watermark.
            foreach ($this->github->recentlyClosed($since->toIso8601String()) as $issue) {
                if (isset($issue['pull_request'])) {
                    continue;
                }
                if (! is_int($issue['number'] ?? null) || ($issue['state'] ?? null) !== 'closed' || ! array_key_exists('state_reason', $issue)) {
                    throw new RuntimeException('Incomplete closed-issue discovery response.');
                }
                if ($issue['state_reason'] !== 'completed') {
                    continue;
                }
                $closed = $this->date($issue['closed_at'] ?? null);
                if ($closed->lt($startsAt) || $closed->gt($now)) {
                    continue;
                }
                $candidates[] = ['issue_number' => $issue['number'], 'closed_at' => $closed->format('Y-m-d H:i:s')];
            }
            $summary['discovered'] = count($candidates);
            if (! $dryRun) {
                DB::transaction(function () use ($candidates, $state, $payload, $now) {
                    foreach ($candidates as $candidate) {
                        IssueCompletionCheck::firstOrCreate($candidate);
                    }
                    $state->update(['payload' => [...$payload, 'scan_since' => $now->toIso8601String(), 'last_tick_utc' => $now->toIso8601String()]]);
                });
            }
            $checks = IssueCompletionCheck::whereIn('status', ['pending', 'failed'])
                ->where('closed_at', '<=', $now->subMinutes(5)->format('Y-m-d H:i:s'))
                ->orderBy('attempts')->orderBy('closed_at')->limit(50)->get();
            if ($dryRun) {
                foreach ($candidates as $candidate) {
                    if ($this->date($candidate['closed_at'])->lte($now->subMinutes(5))
                        && ! IssueCompletionCheck::where($candidate)->exists()) {
                        $checks->push(new IssueCompletionCheck($candidate));
                    }
                }
            }
            foreach ($checks as $check) {
                try {
                    if (! $dryRun) {
                        $check->increment('attempts');
                    }
                    $result = $this->check($check, $now, $dryRun);
                    if ($result === 'needs_reconciliation') {
                        $summary['failed']++;
                    } else {
                        $summary[$result]++;
                    }
                } catch (Throwable $error) {
                    $summary['failed']++;
                    if (! $dryRun) {
                        $check->update(['status' => 'failed', 'last_error' => $error->getMessage()]);
                    }
                }
            }
            if ($summary['failed'] || IssueCompletionCheck::where('status', 'needs_reconciliation')->exists()) {
                $summary['status'] = 'failed';
            }
        } catch (Throwable $error) {
            $summary['status'] = 'failed';
            $summary['last_error'] = $error->getMessage();
        } finally {
            $summary['api_calls'] = $this->github->calls;
            try {
                if (! $dryRun && $state) {
                    $state->refresh();
                    $state->update(['payload' => [...$state->payload, 'last_tick_utc' => $now->toIso8601String(), 'last_result' => $summary]]);
                }
            } finally {
                $lock?->release();
            }
        }

        return $summary;
    }

    private function check(IssueCompletionCheck $check, CarbonImmutable $now, bool $dryRun): string
    {
        $issue = $this->github->issue($check->issue_number);
        if (($issue['state'] ?? null) === 'open' && $check->reopen_attempted_at) {
            return $this->finish($check, 'reopened', $dryRun);
        }
        if (! $this->sameClosure($issue, $check)) {
            return $this->finish($check, 'stale', $dryRun);
        }
        $events = $this->github->timeline($check->issue_number);
        $lastClose = $lastReopen = null;
        foreach ($events as $event) {
            if (($event['event'] ?? null) === 'closed') {
                $lastClose = $this->date($event['created_at'] ?? null);
            } elseif (($event['event'] ?? null) === 'reopened') {
                $lastReopen = $this->date($event['created_at'] ?? null);
            }
        }
        if (! $lastClose) {
            throw new RuntimeException('Closure event missing from GitHub timeline.');
        }
        if (! $lastClose->equalTo($check->closed_at)) {
            return $this->finish($check, 'stale', $dryRun);
        }
        $cycle = $lastReopen ?? $this->date($issue['created_at'] ?? null);
        $comments = $this->github->comments($check->issue_number);
        if ($url = $this->report($comments, $issue, $cycle)) {
            return $this->finish($check, 'verified', $dryRun, ['report_url' => $url]);
        }
        // Fresh state/comments protect against reports added during pagination.
        $issue = $this->github->issue($check->issue_number);
        if (! $this->sameClosure($issue, $check)) {
            return $this->finish($check, 'stale', $dryRun);
        }
        $comments = $this->github->comments($check->issue_number);
        if ($url = $this->report($comments, $issue, $cycle)) {
            return $this->finish($check, 'verified', $dryRun, ['report_url' => $url]);
        }
        if ($dryRun) {
            return 'would_reopen';
        }
        $marker = CompletionReport::MARKER.$check->closed_at->toIso8601ZuluString().' -->';
        $reminder = collect($comments)->first(fn ($comment) => str_contains($comment['body'] ?? '', $marker));
        if (! $reminder) {
            if ($check->comment_attempted_at) {
                return $this->finish($check, 'needs_reconciliation', false, ['last_error' => 'Previous comment POST unconfirmed and marker absent; reconcile manually before retrying.']);
            }
            $check->update(['comment_attempted_at' => $now]);
            try {
                $url = $this->github->comment($check->issue_number, $this->reminder($issue, $marker));
            } catch (RuntimeException $error) {
                // A definite rejection/no-send can retry hourly. Timeouts and 5xx
                // remain uncertain and must reconcile the persisted marker first.
                if (in_array($error->getCode(), [400, 401, 403, 404, 410, 422, 429, 1001], true)) {
                    $check->update(['comment_attempted_at' => null]);
                }
                throw $error;
            }
            $check->update(['reminder_url' => $url]);
        }
        $issue = $this->github->issue($check->issue_number);
        if (! $this->sameClosure($issue, $check)) {
            return $this->finish($check, 'stale', false);
        }
        $check->update(['reopen_attempted_at' => $now]);
        $this->github->reopen($check->issue_number);

        return $this->finish($check, 'reopened', false);
    }

    private function report(array $comments, array $issue, CarbonImmutable $cycle): ?string
    {
        if (! is_array($issue['assignees'] ?? null)) {
            throw new RuntimeException('Incomplete issue assignee data.');
        }
        $assignees = array_map(fn ($user) => strtolower($user['login'] ?? ''), $issue['assignees']);
        foreach ($comments as $comment) {
            if (! is_string($comment['body'] ?? null)) {
                throw new RuntimeException('Incomplete GitHub comment body.');
            }
            if (! CompletionReport::valid($comment['body'])) {
                continue;
            }
            if (! is_array($comment['user'] ?? null) || ! isset($comment['user']['type'])) {
                throw new RuntimeException('Incomplete report author data.');
            }
            $user = $comment['user'];
            if ($user['type'] !== 'User') {
                continue;
            }
            $updated = $this->date($comment['updated_at'] ?? null);
            if ($updated->gt(CarbonImmutable::now('UTC'))) {
                throw new RuntimeException('Report timestamp is ahead of the web clock; retry after clock reconciliation.');
            }
            if ($updated->lt($cycle)) {
                continue;
            }
            $login = $user['login'] ?? '';
            if (! is_string($login) || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9-]*$/', $login)) {
                throw new RuntimeException('Invalid report author login.');
            }
            $allowed = in_array(strtolower($login), $assignees, true)
                || ($this->trusted[$login] ??= $this->github->trusted($login));
            if ($allowed) {
                $url = $comment['html_url'] ?? '';
                if (! $this->github->matchesCommentUrl($issue['number'], $url)) {
                    throw new RuntimeException('Incomplete report URL.');
                }

                return $url;
            }
        }

        return null;
    }

    private function sameClosure(array $issue, IssueCompletionCheck $check): bool
    {
        return ! isset($issue['pull_request']) && ($issue['state'] ?? null) === 'closed'
            && ($issue['state_reason'] ?? null) === 'completed'
            && $this->date($issue['closed_at'] ?? null)->equalTo($check->closed_at);
    }

    private function date(mixed $value): CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            throw new RuntimeException('Missing issue-completion timestamp.');
        }
        try {
            return CarbonImmutable::parse($value, 'UTC')->utc();
        } catch (Throwable) {
            throw new RuntimeException('Invalid issue-completion timestamp.');
        }
    }

    private function finish(IssueCompletionCheck $check, string $status, bool $dryRun, array $extra = []): string
    {
        if (! $dryRun) {
            $check->update(['status' => $status, 'last_error' => null, ...$extra]);
        }

        return $status;
    }

    private function reminder(array $issue, string $marker): string
    {
        $mentions = collect($issue['assignees'])->filter(fn ($user) => ($user['type'] ?? null) === 'User')
            ->map(fn ($user) => '@'.$user['login'])->implode(' ');

        return $marker."\n".($mentions ?: 'Penanggung jawab issue').", laporan penyelesaian manusia belum ditemukan. Issue ini dibuka kembali oleh pemeriksaan web setiap jam (jeda minimum 5 menit).\n\n"
            ."Tulis komentar berikut, lalu tutup kembali sebagai **Completed**:\n\n"
            ."Selesai: [apa yang sudah dilakukan dan hasilnya]\nTindak lanjut: [langkah berikutnya + penanggung jawab/link issue, atau Tidak ada]\n\n"
            ."Kedua field wajib terisi minimal 1 karakter setelah spasi di awal/akhir dihapus. Komentar harus dari assignee atau kolaborator triage/write/maintain/admin, bukan bot. Setelah direopen, buat atau perbarui laporan untuk siklus terbaru. Jika pekerjaan inti belum selesai, biarkan issue terbuka. Jangan menaruh data pribadi buyer di GitHub.\n\n"
            .'_Pemeriksaan ini memvalidasi format laporan, bukan membuktikan kebenaran pekerjaan._';
    }
}
