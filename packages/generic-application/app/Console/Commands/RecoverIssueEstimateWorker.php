<?php

namespace App\Console\Commands;

use App\Models\RecurringIssueState;
use App\Services\IssueOperations\EstimateCheckpoint;
use App\Services\IssueOperations\EstimateRecoverySnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

                                                                       
class RecoverIssueEstimateWorker extends Command
{
    protected $signature = 'issues:recover-estimate-worker {--state-sha=} {--project-sha=} {--apply}';

    protected $description = 'Preview or reconcile a stopped estimator after lock expiry and complete Project readback.';

    public function handle(EstimateRecoverySnapshot $snapshots): int
    {
        $lock = null;
        try {
            if ($this->option('apply')) {
                $lock = Cache::lock('organization-issue-operations', 7200);
                if (! $lock->get()) {
                    $lock = null;
                    throw new RuntimeException('Operations lease is still held. Wait for expiry; never force-release it.');
                }
            }
            $stage = RecurringIssueState::where('key', 'issue-operations:estimate')->firstOrFail();
            $raw = $stage->getRawOriginal('payload');
            $sha = hash('sha256', $raw);
            $payload = $stage->payload;
            if (! in_array($payload['status'] ?? null, ['processing', 'interrupted'], true)
                || empty($payload['started_at']) || CarbonImmutable::parse($payload['started_at'])->addSeconds(660)->isFuture()) {
                throw new RuntimeException('Estimator is not a stopped worker outside its execution budget.');
            }
            $latest = [];
            foreach ($payload['journal'] ?? [] as $entry) {
                $latest[($entry['method'] ?? '').'|'.($entry['path'] ?? '').'|'.($entry['fingerprint'] ?? '')] = $entry;
            }
            foreach ($latest as $entry) {
                if (! in_array($entry['status'] ?? null, ['confirmed', 'rejected'], true)) {
                    throw new RuntimeException('Unresolved write remains. Reconcile that exact operation first.');
                }
            }
            $worker = isset($payload['worker_id']) ? RecurringIssueState::where('key', 'issue-estimate-worker:'.$payload['worker_id'])->first()?->payload : null;
            if (isset($payload['worker_id']) && (! $worker || ($worker['sequence'] ?? null) !== ($payload['checkpoint_sequence'] ?? null)
                || ! is_array($worker['output']['journal'] ?? null)
                || ! EstimateCheckpoint::sameJson($worker['output']['journal'], $payload['journal'] ?? []))) {
                throw new RuntimeException('Durable worker checkpoint is missing or changed.');
            }
            $project = $snapshots->read();
                                                                                   
                                                                                       
            if (! isset($payload['worker_id'])) {
                foreach ($project['items'] as $estimate) {
                    if ($estimate && (empty($estimate['updatedAt']) || CarbonImmutable::parse($estimate['updatedAt'])->gte(CarbonImmutable::parse($payload['started_at'])))) {
                        throw new RuntimeException('Legacy worker has post-start Estimate changes; manual reconciliation required.');
                    }
                }
            }
            foreach ($latest as $entry) {
                if ($entry['status'] !== 'confirmed') {
                    continue;
                }
                $target = $entry['target'] ?? [];
                if (($entry['method'] ?? null) !== 'POST' || ($entry['path'] ?? null) !== '/graphql'
                    || ($target['projectId'] ?? null) !== $project['project'] || ($target['fieldId'] ?? null) !== $project['field']
                    || ! isset($project['items'][$target['itemId'] ?? '']['number'])
                    || (float) $project['items'][$target['itemId']]['number'] !== (float) ($target['estimate'] ?? -1)) {
                    throw new RuntimeException('Confirmed Estimate no longer matches Project; no recovery applied.');
                }
            }
            $proof = ['state_sha256' => $sha, 'project_sha256' => $project['sha256'], 'project_items' => count($project['items']),
                'worker' => $payload['worker_id'] ?? 'legacy', 'github_mutations' => 0, 'stage_started' => false];
            if (! $this->option('apply')) {
                $this->line(json_encode(['read_only' => true] + $proof));

                return self::SUCCESS;
            }
            if (! hash_equals($sha, (string) $this->option('state-sha')) || ! hash_equals($project['sha256'], (string) $this->option('project-sha'))) {
                throw new RuntimeException('State or Project changed since preview; no recovery applied.');
            }
            DB::transaction(function () use ($stage, $sha, $raw, $payload, $proof) {
                $row = DB::table('recurring_issue_states')->where('id', $stage->id)->lockForUpdate()->first();
                if (! $row || ! hash_equals($sha, hash('sha256', $row->payload))) {
                    throw new RuntimeException('Stage changed during Project readback.');
                }
                DB::table('recurring_issue_states')->insertOrIgnore(['key' => 'issue-operations-recovery:estimate:'.$sha,
                    'payload' => $raw, 'created_at' => now(), 'updated_at' => now()]);
                if (! hash_equals($sha, hash('sha256', DB::table('recurring_issue_states')->where('key', 'issue-operations-recovery:estimate:'.$sha)->value('payload')))) {
                    throw new RuntimeException('Immutable recovery backup did not match.');
                }
                RecurringIssueState::create(['key' => 'issue-estimate-recovery:'.$sha,
                    'payload' => $proof + ['verified_at' => now('UTC')->toIso8601String()]]);
                $next = $payload;
                $next['status'] = 'failed';                                             
                $next['error'] = 'Stopped estimator reconciled by operator; waiting for a normal pass.';
                $next['reconciled_at'] = now('UTC')->toIso8601String();
                unset($next['completed_at']);
                $stage->update(['payload' => $next]);
            });
            $this->line(json_encode(['status' => 'reconciled'] + $proof));

            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->error(preg_replace('/(?:github_pat_|gh[pousr]_)[A-Za-z0-9_]+/', '[redacted]', $error->getMessage()));

            return self::FAILURE;
        } finally {
            $lock?->release();
        }
    }
}
