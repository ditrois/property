<?php

namespace App\Console\Commands;

use App\Models\RecurringIssueState;
use App\Services\RecurringIssues\RecurringStateStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

                                                                                                  
class ReconcileIssueEstimate extends Command
{
    protected $signature = 'issues:reconcile-estimate
        {--fingerprint= : Exact unresolved mutation fingerprint}
        {--issue= : Expected repository and issue, e.g. owner/repository#123}
        {--state-sha= : Expected stored stage SHA-256, required to apply}
        {--apply : Record verified readback and allow the normal scheduler to resume}';

    protected $description = 'Reconcile one blocked estimate only when its exact value already exists in the configured project.';

    public function handle(): int
    {
        $lock = Cache::lock('organization-issue-operations', 7200);
        if (! $lock->get()) {
            $this->error('Issue operations are busy; no changes made.');

            return self::FAILURE;
        }
        try {
            $state = RecurringIssueState::where('key', 'issue-operations:estimate')->firstOrFail();
            $raw = $state->getRawOriginal('payload');
            $sha = hash('sha256', $raw);
            $payload = $state->payload;
            if (! in_array($payload['status'] ?? null, ['uncertain', 'interrupted'], true)) {
                throw new RuntimeException('Only a blocked estimate stage may be reconciled.');
            }
            if ($this->option('apply') && (! preg_match('/^[a-f0-9]{64}$/D', (string) $this->option('state-sha'))
                || ! hash_equals($sha, $this->option('state-sha')))) {
                throw new RuntimeException('Stage version changed or --state-sha is missing; no changes made.');
            }
            $latest = [];
            foreach ($payload['journal'] ?? [] as $entry) {
                $latest[($entry['method'] ?? '').'|'.($entry['path'] ?? '').'|'.($entry['fingerprint'] ?? '')] = $entry;
            }
            $unresolved = array_values(array_filter($latest, fn ($entry) => in_array($entry['status'] ?? null, ['intent', 'uncertain'], true)));
            $entry = $unresolved[0] ?? [];
            $target = $entry['target'] ?? [];
            $keys = array_keys($target);
            sort($keys);
            if (count($unresolved) !== 1 || ($entry['method'] ?? null) !== 'POST' || ($entry['path'] ?? null) !== '/graphql'
                || ! preg_match('/^[a-f0-9]{64}$/D', (string) $this->option('fingerprint'))
                || ! hash_equals($entry['fingerprint'] ?? '', $this->option('fingerprint'))
                || $keys !== ['estimate', 'fieldId', 'itemId', 'projectId']
                || ! is_numeric($target['estimate']) || ! is_finite((float) $target['estimate']) || $target['estimate'] <= 0) {
                throw new RuntimeException('Expected exactly one matching numeric estimate mutation; no changes made.');
            }
            $issue = (string) $this->option('issue');
            $organization = \App\Support\RuntimePolicy::text('texts.setting_0419');
            $projectNumber = \App\Support\RuntimePolicy::integer('integers.setting_0018');
            if (! preg_match('/^'.preg_quote($organization, '/').'\/[A-Za-z0-9_.-]+#[1-9][0-9]*$/D', $issue)) {
                throw new RuntimeException('An exact configured-organization --issue is required.');
            }
            $token = config('issue_operations.github_token');
            if (! is_string($token) || trim($token) === '') {
                throw new RuntimeException('Existing issue operations credential is missing.');
            }
            $query = <<<'GRAPHQL'
query($id:ID!, $organization:String!, $projectNumber:Int!) {
  organization(login:$organization) { projectV2(number:$projectNumber) {
    id field(name:"Estimate") { ... on ProjectV2Field {id dataType} }
  } }
  node(id:$id) { ... on ProjectV2Item {
    id isArchived project {id}
    content {__typename ... on Issue {url repository {isArchived hasIssuesEnabled}}}
    fieldValueByName(name:"Estimate") { ... on ProjectV2ItemFieldNumberValue {number} }
  } }
}
GRAPHQL;
                                                                                    
            $response = Http::withToken($token)->acceptJson()->connectTimeout(10)->timeout(30)
                ->post('https://api.github.com/graphql', ['query' => $query, 'variables' => ['id' => $target['itemId'], 'organization' => $organization, 'projectNumber' => $projectNumber]]);
            $data = $response->json('data');
            $project = $data['organization']['projectV2'] ?? [];
            $item = $data['node'] ?? [];
            $expectedUrl = 'https://github.com/'.str_replace('#', '/issues/', $issue);
            if (! $response->successful() || $response->json('errors') || ($project['id'] ?? null) !== $target['projectId']
                || ($project['field']['id'] ?? null) !== $target['fieldId'] || ($project['field']['dataType'] ?? null) !== 'NUMBER'
                || ($item['id'] ?? null) !== $target['itemId'] || ($item['project']['id'] ?? null) !== $target['projectId']
                || ($item['isArchived'] ?? true) !== false || ($item['content']['__typename'] ?? null) !== 'Issue'
                || ($item['content']['url'] ?? null) !== $expectedUrl
                || ($item['content']['repository']['isArchived'] ?? null) !== false
                || ($item['content']['repository']['hasIssuesEnabled'] ?? null) !== true) {
                throw new RuntimeException('Project, field or issue readback does not match the journal; no changes made.');
            }
            $value = $item['fieldValueByName']['number'] ?? null;
            if ($value === null || (float) $value !== (float) $target['estimate']) {
                throw new RuntimeException('Estimate is missing or different. Reconcile it externally before unlocking; this command never overwrites a value.');
            }
            if (! $this->option('apply')) {
                $this->line(json_encode(['read_only' => true, 'state_sha256' => $sha, 'issue' => $expectedUrl,
                    'estimate' => $value, 'fingerprint' => $entry['fingerprint'], 'can_reconcile' => true]));

                return self::SUCCESS;
            }
            $timestamp = now('UTC')->toIso8601String();
            $entry['status'] = 'confirmed';
            $entry['result'] = ['data' => ['updateProjectV2ItemFieldValue' => ['projectV2Item' => ['id' => $item['id']]]]];
            $entry['reconciliation'] = ['verified_by' => 'operator-readback', 'verified_at' => $timestamp, 'issue_url' => $expectedUrl, 'estimate' => $value];
            $payload['journal'][] = $entry;
            $payload['status'] = 'failed';                                                         
            $payload['error'] = 'Operator verified the pending estimate; waiting for a normal estimator pass.';
            $payload['reconciled_at'] = $timestamp;
            unset($payload['completed_at']);
            DB::transaction(function () use ($state, $raw, $sha, $payload, $entry) {
                $row = DB::table('recurring_issue_states')->where('id', $state->id)->lockForUpdate()->first();
                if (! $row || ! hash_equals($sha, hash('sha256', $row->payload))) {
                    throw new RuntimeException('Stage changed during readback; no recovery performed.');
                }
                DB::table('recurring_issue_states')->insertOrIgnore([
                    'key' => 'issue-operations-recovery:estimate:'.$sha, 'payload' => $raw,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $backup = DB::table('recurring_issue_states')->where('key', 'issue-operations-recovery:estimate:'.$sha)->value('payload');
                if (! is_string($backup) || ! hash_equals($sha, hash('sha256', $backup))) {
                    throw new RuntimeException('Recovery backup could not be verified; no recovery performed.');
                }
                                                                            
                                                                               
                DB::table('recurring_issue_states')->insert([
                    'key' => 'issue-operations-recovery-receipt:estimate:'.$sha,
                    'payload' => json_encode(['original_state_sha256' => $sha, 'receipt' => $entry], JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('recurring_issue_states')->where('id', $state->id)->update([
                    'payload' => app(RecurringStateStorage::class)->encode($payload), 'updated_at' => now(),
                ]);
            });
            $this->line(json_encode(['status' => 'reconciled', 'github_mutations' => 0, 'stage_started' => false,
                'issue' => $expectedUrl, 'estimate' => $value, 'original_stage_backup_sha256' => $sha]));

            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->error(preg_replace('/(?:github_pat_|gh[pousr]_)[A-Za-z0-9_]+/', '[redacted]', $error->getMessage()));

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
