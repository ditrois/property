<?php

namespace App\Services\IssueOperations;

use App\Models\RecurringIssueState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

class IssueOperationsRunner
{
    public const STAGES = ['intake', 'incidents', 'assignees', 'backfill', 'estimate', 'stale', 'mirror-alert'];

    public function run(string $stage = 'all', bool $dryRun = false): array
    {
        if (! in_array($stage, [...self::STAGES, 'all'], true)) {
            throw new RuntimeException('Unsupported issue operation.');
        }
        if (! $dryRun && ! config('issue_operations.enabled')) {
            return ['status' => 'disabled'];
        }
        $activation = config('issue_operations.starts_at');
        if (! is_string($activation) || ! preg_match('/^\d{4}-\d{2}-\d{2}T/', $activation)) {
            return ['status' => 'failed', 'error' => 'An explicit ISSUE_OPERATIONS_STARTS_AT is required, including for shadow reads.'];
        }
        try {
            $activation = CarbonImmutable::parse($activation)->utc();
        } catch (Throwable) {
            return ['status' => 'failed', 'error' => 'Invalid cutover timestamp.'];
        }
        if ($activation->isFuture()) {
            return ['status' => 'not_started'];
        }
        $lock = Cache::lock('organization-issue-operations', 7200);
        if (! $lock->get()) {
            return ['status' => 'locked'];
        }
        try {
            $results = [];
            foreach ($stage === 'all' ? self::STAGES : [$stage] as $name) {
                $results[$name] = $this->stage($name, $activation, $dryRun);
            }

            return ['status' => collect($results)->contains(fn ($result) => in_array($result['status'], ['failed', 'uncertain', 'interrupted'], true)) ? 'failed' : 'completed', 'stages' => $results];
        } finally {
            $lock->release();
        }
    }

    private function stage(string $name, CarbonImmutable $activation, bool $dryRun): array
    {
        $key = 'issue-operations:'.$name;
        $record = RecurringIssueState::where('key', $key)->first();
        $payload = $record?->payload ?? [];
        if (! $dryRun && in_array($payload['status'] ?? '', ['processing', 'uncertain', 'interrupted'], true)) {
            return ['status' => 'interrupted', 'error' => 'Previous write outcome needs reconciliation; no automatic replay.'];
        }
        $cadence = in_array($name, ['assignees', 'backfill', 'estimate'], true) ? 6 : 1;
        if (! $dryRun && isset($payload['completed_at']) && CarbonImmutable::parse($payload['completed_at'])->addHours($cadence)->isFuture()) {
            return ['status' => 'not_due'];
        }
        $now = CarbonImmutable::now('UTC');
        $run = bin2hex(random_bytes(16));
        $directory = storage_path('app/private/issue-operations/'.$run);
        File::ensureDirectoryExists($directory, 0700);
        $input = [
            'stage' => $name, 'dry_run' => $dryRun,
            'property_tracker_identity_enabled' => PropertyTrackerIdentity::routingEnabled(),
            'activation' => $activation->format('Y-m-d\TH:i:s\Z'), 'now' => $now->format('Y-m-d\TH:i:s\Z'),
            'state' => $payload['state'] ?? [], 'resume' => $payload['journal'] ?? [],
        ];
        if ($name === 'estimate' && ! $dryRun) {
            $input['checkpoint'] = ['run' => $run, 'php' => PHP_BINARY, 'artisan' => base_path('artisan')];
        }
        // JSON objects, not PHP's [] encoding: Node keeps keyed cursors/IDs.
        if ($input['state'] === []) {
            $input['state'] = (object) [];
        }
        File::put($directory.'/input.json', json_encode($input, JSON_THROW_ON_ERROR));
        if (! $dryRun) {
            RecurringIssueState::updateOrCreate(['key' => $key], ['payload' => array_merge($payload, [
                'status' => 'processing', 'started_at' => $now->toIso8601String(),
                ...($name === 'estimate' ? ['worker_id' => $run, 'checkpoint_sequence' => 0] : []),
            ])]);
        }
        try {
            $process = Process::path(base_path())->env([
                'ISSUE_OPERATIONS_TOKEN' => config('issue_operations.github_token'),
                'DEEPSEEK_API_KEY' => config('issue_operations.deepseek_key'),
            ])->timeout(600)->run([
                config('issue_operations.node_binary'), resource_path('issue-operations/run.mjs'),
                $directory.'/input.json', $directory.'/output.json',
            ]);
            if (! File::exists($directory.'/output.json')) {
                throw new RuntimeException('Issue worker produced no journal; reconcile before retry.');
            }
            $result = json_decode(File::get($directory.'/output.json'), true, flags: JSON_THROW_ON_ERROR);
            if (! in_array($result['status'] ?? '', ['completed', 'failed', 'uncertain'], true) || ! is_array($result['journal'] ?? null)) {
                throw new RuntimeException('Worker was interrupted; reconcile before retry.');
            }
            if (! $process->successful() && $result['status'] === 'completed') {
                throw new RuntimeException('Worker exit status did not confirm completion.');
            }
            if ($name === 'estimate' && ! $dryRun) {
                $checkpoint = RecurringIssueState::where('key', 'issue-estimate-worker:'.$run)->first()?->payload;
                if (! $checkpoint || ! hash_equals($checkpoint['output_sha256'], hash_file('sha256', $directory.'/output.json'))) {
                    throw new RuntimeException('Estimator final checkpoint was not durably acknowledged.');
                }
            }
            if (! $dryRun) {
                // Per-issue checkpoints are committed only after that issue's
                // writes. Keep partial progress to avoid starving later repos
                // when a large sweep reaches its bounded API budget.
                $result['started_at'] = $now->toIso8601String();
                $result['last_tick_utc'] = CarbonImmutable::now('UTC')->toIso8601String();
                if ($name === 'estimate') {
                    $result['worker_id'] = $run;
                    $result['checkpoint_sequence'] = $checkpoint['sequence'] ?? 0;
                }
                if ($result['status'] === 'completed') {
                    $result['completed_at'] = CarbonImmutable::now('UTC')->toIso8601String();
                    $result['journal'] = [];
                }
                RecurringIssueState::updateOrCreate(['key' => $key], ['payload' => $result]);
            }

            return [
                'status' => $result['status'], 'requests' => $result['requests'],
                'error' => $result['error'] ?? null, 'failures' => $result['failures'] ?? 0,
                'repositories' => $result['repository_count'] ?? null,
            ];
        } catch (Throwable) {
            if (! $dryRun) {
                // Never replace newer write-ahead receipts with the pre-run snapshot.
                $latest = $name === 'estimate' ? RecurringIssueState::where('key', $key)->first()?->payload ?? $payload : $payload;
                RecurringIssueState::updateOrCreate(['key' => $key], ['payload' => array_merge($latest, [
                    'status' => 'interrupted', 'error' => 'Worker interrupted; reconcile its private journal before retry.',
                ])]);
            }

            return ['status' => 'interrupted', 'error' => 'Worker interrupted; no automatic replay.'];
        } finally {
            // Failed journals are retained privately for investigation. A lost
            // ephemeral file cannot unlock a DB stage marked interrupted.
            if ($dryRun || (($result['status'] ?? '') === 'completed')) {
                File::deleteDirectory($directory);
            }
        }
    }
}
