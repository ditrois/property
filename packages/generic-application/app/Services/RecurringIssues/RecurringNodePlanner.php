<?php

namespace App\Services\RecurringIssues;

use App\Models\RecurringIssueRun;
use App\Models\RecurringIssueState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

class RecurringNodePlanner
{
    public function __construct(private RecurringGitHubClient $github) {}

    public function run(array $task, CarbonImmutable $due, bool $dryRun = false): array
    {
        $task['repository'] = RecurringGitHubClient::historyRepository($task['repository']);
        $ledgerKey = $this->ledgerKey($task);
        $lock = $dryRun ? null : Cache::lock('recurring-ledger:'.$ledgerKey, 3600);
        if ($lock && ! $lock->get()) {
            return [['task' => $task['id'], 'status' => 'locked']];
        }
        $directory = null;
        try {
            $run = $dryRun ? null : RecurringIssueRun::firstOrCreate([
                'task_id' => $task['id'], 'scope' => '_planner', 'occurrence_at' => $due->utc()->format('Y-m-d H:i:s'),
            ], ['repository' => $task['repository'], 'status' => 'processing']);
            if ($run && in_array($run->status, ['created', 'skipped'], true)) {
                return [['task' => $task['id'], 'status' => $run->status]];
            }
            if ($run?->next_retry_at?->isFuture()) {
                return [['task' => $task['id'], 'status' => 'retry_pending']];
            }
            $run?->increment('attempts');
            $issues = $this->github->issues($task['repository'], 'all', true);
            $this->reconcileUnconfirmed($task, $issues, $dryRun);
            $ledger = RecurringIssueState::where('key', $ledgerKey)->first()?->payload ?? $this->seedLedger($task);
            $previousAssignments = $ledger['assignments'];
            $directory = storage_path('app/private/recurring-issues/'.bin2hex(random_bytes(16)));
            File::ensureDirectoryExists($directory, 0700);
            File::put($directory.'/ledger.json', json_encode($ledger, JSON_THROW_ON_ERROR));
            File::put($directory.'/issues.json', json_encode($issues, JSON_THROW_ON_ERROR));
            $dueWita = $due->setTimezone('Asia/Makassar');
            $hasTodayAssignments = collect($ledger['assignments'])->contains(fn ($assignment) => $assignment['date'] === $dueWita->format('Y-m-d'));
            // An hourly catch-up must recover a missed midnight reservation;
            // otherwise NEW_PROPERTY_CHECK_ONLY could silently skip all day.
            $hourly = $due->minute === 5 && $hasTodayAssignments;
            $result = Process::path(base_path())->env([
                'GITHUB_REPOSITORY' => $task['repository'],
                // This is an offline bridge sentinel, NOT a real GitHub token.
                'GITHUB_TOKEN' => 'offline-planner-no-write-access',
                'LEDGER_PATH' => $directory.'/ledger.json',
                'ACCOUNTS_PATH' => base_path($task['accounts']),
                'PROPERTY_API_BASE' => config('recurring_issues.property_api_base'),
                'TASK_DATE' => $dueWita->format('Y-m-d'),
                'NEW_PROPERTY_CHECK_ONLY' => $hourly ? '1' : '0',
                'DRY_RUN' => '0',
            ])->timeout(180)->run([
                config('recurring_issues.node_binary'), base_path('.github/scripts/recurring-web-planner.mjs'),
                base_path($task['script']), $directory.'/issues.json', $directory.'/journal.json',
            ]);
            if (! $result->successful()) {
                throw new RuntimeException('Marketplace planner failed: '.mb_substr($result->errorOutput(), 0, 2000));
            }
            $operations = json_decode(File::get($directory.'/journal.json'), true, flags: JSON_THROW_ON_ERROR);
            $ledger = json_decode(File::get($directory.'/ledger.json'), true, flags: JSON_THROW_ON_ERROR);
            $this->validateLedger($ledger);
            if (! $dryRun) {
                // Reservations survive even if a later GitHub request fails.
                // The next planner run reuses them instead of selecting again.
                DB::transaction(function () use ($task, $due, $operations, $ledgerKey, $ledger, $previousAssignments) {
                    RecurringIssueState::updateOrCreate(['key' => $ledgerKey], ['payload' => $ledger]);
                    foreach ($operations as $operation) {
                        if ($operation['method'] === 'POST' && isset($operation['planned_number'])) {
                            if (! is_int($operation['planned_number']) || $operation['planned_number'] < 900000000) {
                                throw new RuntimeException('Invalid offline planner issue reference; no POST attempted.');
                            }
                            $rows = array_values(array_filter($ledger['assignments'], fn ($row) => ($row['issue_number'] ?? null) === $operation['planned_number']
                                && ! collect($previousAssignments)->contains(fn ($old) => $this->reservationIdentity($old) === $this->reservationIdentity($row)
                                    && ($old['issue_number'] ?? null) === $operation['planned_number'])));
                            RecurringIssueState::firstOrCreate([
                                'key' => $this->issueLinkKey($task, hash('sha256', $operation['payload']['title']), $due),
                            ], ['payload' => [
                                'planned_number' => $operation['planned_number'],
                                'reservations' => array_map($this->reservationIdentity(...), $rows),
                            ]]);
                        }
                    }
                });
            }
            $results = [];
            foreach ($operations as $operation) {
                $results[] = $this->apply($task, $due, $operation, $issues, $dryRun);
            }
            $run?->update(['status' => $operations === [] ? 'skipped' : 'created', 'last_error' => null, 'next_retry_at' => null]);

            return $results ?: [['task' => $task['id'], 'status' => $dryRun ? 'would_skip' : 'skipped', 'reason' => 'Planner has no changes.']];
        } catch (Throwable $error) {
            if (isset($run) && $run) {
                $run->update(['status' => 'failed', 'last_error' => mb_substr($error->getMessage(), 0, 4000), 'next_retry_at' => now()->addMinutes(5)]);
            }

            return [['task' => $task['id'], 'status' => 'failed', 'error' => $error->getMessage()]];
        } finally {
            if ($directory) {
                File::deleteDirectory($directory);
            }
            $lock?->release();
        }
    }

    public function ledgerKey(array $task): string
    {
        return str_contains($task['ledger'], 'lelang') ? 'marketplace-lelang' : 'marketplace-properties';
    }

    public function validateLedger(array $ledger): void
    {
        app(MarketplaceInventory::class)->validate($ledger);
        if (! is_array($ledger['assignments'] ?? null) || ! array_is_list($ledger['assignments'])) {
            throw new RuntimeException('Ledger must contain an assignments array.');
        }
        foreach ($ledger['assignments'] as $assignment) {
            if (! is_array($assignment) || ! is_string($assignment['account'] ?? null)
                || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $assignment['date'] ?? '')
                || ! in_array($assignment['status'] ?? '', ['assigned', 'published', 'failed', 'cancelled', 'rejected', 'skipped', 'unavailable', 'deleted'], true)) {
                throw new RuntimeException('Ledger contains an invalid reservation; existing history was not replaced.');
            }
        }
    }

    private function seedLedger(array $task): array
    {
        // Import the LAST Git-backed ledger, rather than an old deployed copy.
        // A failed import is never treated as an empty posting history.
        $response = $this->github->plannerLedger($task['repository'], $task['ledger']);
        if (! $response->successful() || $response->json('encoding') !== 'base64') {
            throw new RuntimeException('Cannot safely import the current Marketplace ledger from GitHub.');
        }
        $decoded = base64_decode($response->json('content'), true);
        if ($decoded === false) {
            throw new RuntimeException('Invalid GitHub ledger encoding.');
        }
        $ledger = json_decode($decoded, true, flags: JSON_THROW_ON_ERROR);
        $this->validateLedger($ledger);

        return $ledger;
    }

    private function apply(array $task, CarbonImmutable $due, array $operation, array $issues, bool $dryRun): array
    {
        $payload = $operation['payload'];
        $method = $operation['method'];
        $number = $operation['number'];
        $path = '/repos/'.$task['repository'].'/issues'.($method === 'PATCH' ? '/'.$number : '');
        if (! in_array($method, ['POST', 'PATCH'], true) || $operation['path'] !== $path
            || ($method === 'PATCH' && (! is_int($number) || $number < 1))
            || ! is_string($payload['title'] ?? null) || ! is_string($payload['body'] ?? null)) {
            throw new RuntimeException('Invalid Marketplace planner mutation.');
        }
        $payload['body'] = app(ListingExecutionContext::class)->append($task, $due, $payload['body']);
        $scope = hash('sha256', $payload['title']);
        $marker = '<!-- recurring-planner task='.$task['id'].' scope='.$scope.' occurrence='.$due->utc()->format('Y-m-d\TH:i:s\Z').' -->';
        if ($method === 'POST') {
            $payload['body'] = $this->preserveProgress('', $payload['body']);
        }
        if ($method === 'PATCH') {
            if (! collect($issues)->contains('number', $number)) {
                throw new RuntimeException('Marketplace patch target is not in the verified snapshot.');
            }
            // Planning can take minutes; use the latest operator progress, not
            // the earlier list snapshot, immediately before reconciliation.
            $response = $this->github->plannerIssue($task['repository'], $number);
            $existing = $response->json();
            if (! $response->successful() || ($existing['number'] ?? null) !== $number || ! is_string($existing['body'] ?? null)) {
                throw new RuntimeException('Cannot safely read latest Marketplace issue progress; PATCH skipped.');
            }
            if (! $dryRun) {
                RecurringIssueState::firstOrCreate(['key' => 'issue-original:'.$task['repository'].':'.$number], ['payload' => [
                    'body' => $existing['body'], 'updated_at' => $existing['updated_at'] ?? null,
                ]]);
                RecurringIssueState::updateOrCreate(['key' => 'issue-body:'.$task['repository'].':'.$number], ['payload' => [
                    'body' => $existing['body'], 'updated_at' => $existing['updated_at'] ?? null,
                ]]);
            }
            $payload['body'] = $this->preserveProgress($existing['body'] ?? '', $payload['body']);
            // Never reset labels/assignees modified by an operator.
            unset($payload['labels'], $payload['assignees']);
        }
        $payload['body'] .= "\n\nLedger reservasi/history: ".rtrim(config('app.url'), '/')."/dashboard/recurring-issue-monitor\n\n".$marker;
        if (mb_strlen($payload['body']) > 65536 || mb_strlen($payload['title']) > 256) {
            throw new RuntimeException('Marketplace payload exceeds the GitHub issue size limit; no mutation attempted.');
        }
        if ($dryRun) {
            return ['task' => $task['id'], 'status' => 'would_'.strtolower($method), 'payload' => $payload];
        }
        $record = RecurringIssueRun::firstOrCreate([
            'task_id' => $task['id'], 'scope' => $scope, 'occurrence_at' => $due->utc()->format('Y-m-d H:i:s'),
        ], ['repository' => $task['repository'], 'status' => 'processing']);
        if ($record->status === 'created') {
            DB::transaction(fn () => $this->resolveIssueLink($task, $record, $record->issue_url));

            return ['task' => $task['id'], 'status' => 'created', 'issue_url' => $record->issue_url];
        }
        $record->increment('attempts');
        if ($method === 'POST') {
            $claimed = RecurringIssueRun::whereKey($record->id)->whereNull('post_attempted_at')
                ->update(['post_attempted_at' => CarbonImmutable::now('UTC')]);
            if ($claimed !== 1) {
                throw new RuntimeException('Marketplace POST was already claimed; reconcile instead of creating again.');
            }
            $url = $this->github->create($task['repository'], $payload);
        } else {
            // Idempotent PATCH: no new issue, and never reset checked items.
            $response = $this->github->patchPlannerIssue($task['repository'], $number, $payload);
            if (! $response->successful()) {
                throw new RuntimeException('Marketplace reconciliation PATCH failed (HTTP '.$response->status().').');
            }
            $url = $this->github->issueUrl($task['repository'], $number);
        }
        DB::transaction(function () use ($task, $record, $url) {
            $this->resolveIssueLink($task, $record, $url);
            $record->update(['status' => 'created', 'issue_url' => $url]);
        });

        return ['task' => $task['id'], 'status' => $method === 'POST' ? 'created' : 'updated', 'issue_url' => $url];
    }

    private function reconcileUnconfirmed(array $task, array $issues, bool $dryRun): void
    {
        $unconfirmed = RecurringIssueRun::where('task_id', $task['id'])->whereNotNull('post_attempted_at')
            ->whereIn('status', ['processing', 'failed'])->get();
        foreach ($unconfirmed as $run) {
            $marker = '<!-- recurring-planner task='.$task['id'].' scope='.$run->scope.' occurrence='.$run->occurrence_at->utc()->format('Y-m-d\TH:i:s\Z').' -->';
            $matches = collect($issues)->filter(fn ($issue) => str_contains($issue['body'] ?? '', $marker));
            if ($matches->count() !== 1) {
                throw new RuntimeException('Marketplace issue creation is unconfirmed; automatic POST retry blocked. Inspect the run before continuing.');
            }
            $issue = $matches->first();
            if (! $dryRun) {
                $url = $this->github->issueUrl($task['repository'], $issue['number']);
                DB::transaction(function () use ($task, $run, $url) {
                    $this->resolveIssueLink($task, $run, $url);
                    $run->update(['status' => 'created', 'issue_url' => $url]);
                });
            }
        }
    }

    private function issueLinkKey(array $task, string $scope, CarbonImmutable $due): string
    {
        return 'planner-issue-link:'.hash('sha256', RecurringGitHubClient::historyRepository($task['repository']).'|'.$task['id'].'|'.$scope.'|'.$due->utc()->format('Y-m-d H:i:s'));
    }

    private function reservationIdentity(array $row): array
    {
        $identity = [];
        foreach (['account', 'date', 'auction_id', 'property_id', 'lot_id', 'variant'] as $key) {
            if (array_key_exists($key, $row)) {
                $identity[$key] = $row[$key];
            }
        }

        return $identity;
    }

    /** Caller holds the ledger lock and DB transaction, including operator recovery. */
    public function resolveIssueLink(array $task, RecurringIssueRun $run, string $url): void
    {
        $link = RecurringIssueState::where('key', $this->issueLinkKey($task, $run->scope, $run->occurrence_at))->first();
        if (! $link) {
            // Older runs have no safe mapping journal; never guess their rows.
            return;
        }
        $issueNumber = $this->github->recordedIssueNumber($task['repository'], $url);
        $state = RecurringIssueState::where('key', $this->ledgerKey($task))->lockForUpdate()->firstOrFail();
        $ledger = $state->payload;
        foreach ($link->payload['reservations'] as $identity) {
            $matches = array_keys(array_filter($ledger['assignments'], fn ($row) => $this->reservationIdentity($row) === $identity
                && in_array($row['issue_number'] ?? null, [$link->payload['planned_number'], $issueNumber], true)));
            if (count($matches) !== 1) {
                throw new RuntimeException('Ambiguous ledger issue reference; reservations were not relinked.');
            }
            $ledger['assignments'][$matches[0]]['issue_number'] = $issueNumber;
        }
        $state->update(['payload' => $ledger]);
        $link->update(['payload' => [...$link->payload, 'issue_url' => $url]]);
    }

    public function preserveProgress(string $old, string $new): string
    {
        $checked = [];
        $states = [];
        foreach ($this->progressLines($old) as [$line, $context]) {
            if (preg_match('/^\s*- \[([ xX])\] (.+)$/', $line, $match)) {
                $key = $context."\n".$match[2];
                $done = strtolower($match[1]) === 'x';
                if (isset($states[$key]) && $states[$key] !== $done) {
                    throw new RuntimeException('Ambiguous Marketplace checklist identity; progress was not overwritten.');
                }
                $states[$key] = $done;
                if ($done) {
                    $checked[$key] = true;
                }
            }
        }
        $new = implode("\n", array_map(function ($entry) use ($checked) {
            [$line, $context] = $entry;
            if (preg_match('/^(\s*- )\[ \] (.+)$/', $line, $match) && isset($checked[$context."\n".$match[2]])) {
                return $match[1].'[x] '.$match[2];
            }

            return $line;
        }, $this->progressLines($new)));
        // Existing planners own content through their generated footer only.
        // Keep operator notes that were appended after it, never overwrite them.
        if (preg_match('/<!-- recurring-generated:end -->(.*)$/s', $old, $notes)
            || preg_match('/Issue ini dibuat otomatis oleh [^\n]+\n(.*)$/s', $old, $notes)) {
            $manual = preg_replace('/\n?Ledger reservasi\/history:[^\n]*|<!-- recurring-planner [^>]+ -->/', '', $notes[1]);
            if (trim($manual) !== '') {
                return "<!-- recurring-generated:start -->\n".$new."\n<!-- recurring-generated:end -->\n\n".trim($manual);
            }
        }

        return "<!-- recurring-generated:start -->\n".$new."\n<!-- recurring-generated:end -->";
    }

    private function progressLines(string $body): array
    {
        $lines = explode("\n", $body);
        $sections = [];
        $result = [];
        foreach ($lines as $index => $line) {
            if (preg_match('/^(#{1,6}) (?:\d+\. )?(.*)$/', $line, $heading)) {
                $level = strlen($heading[1]);
                $sections = array_filter($sections, fn ($key) => $key < $level, ARRAY_FILTER_USE_KEY);
                $identity = $heading[2];
                // A title is not unique. Resolve the source identity before
                // matching any checkbox (including the source-link checkbox).
                $block = [];
                for ($next = $index + 1; $next < count($lines) && ! preg_match('/^#{1,6} /', $lines[$next]); $next++) {
                    $block[] = $lines[$next];
                }
                $block = implode("\n", $block);
                if (preg_match('/\[(Property|Lot) #(\d+)\]\(https?:\/\/[^)]+\)/', $block, $entity)) {
                    $identity = $entity[1].'#'.$entity[2];
                } elseif (preg_match('/^- Auction ID: (.+)$/m', $block, $auction)
                    && preg_match('/^- URL Marketplace: (https:\/\/\S+)$/m', $block, $listing)) {
                    $identity = 'Auction#'.trim($auction[1]).' listing='.$listing[1];
                }
                $sections[$level] = $identity;
            }
            $result[] = [$line, implode(' / ', $sections)];
        }

        return $result;
    }
}
