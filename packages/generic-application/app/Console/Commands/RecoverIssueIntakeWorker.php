<?php

namespace App\Console\Commands;

use App\Models\RecurringIssueState;
use App\Services\IssueOperations\IntakeRecoveryEvidence;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class RecoverIssueIntakeWorker extends Command
{
    protected $signature = 'issues:recover-intake-worker {--run=} {--state-sha=} {--input-sha=} {--output-sha=} {--apply}';

    protected $description = 'Preview/reconcile only a stopped legacy intake with a matching initial zero-write journal.';

    public function handle(IntakeRecoveryEvidence $evidence): int
    {
        $lease = Cache::lock('organization-issue-operations', 7200);
        $held = false;
        try {
            if (! ($held = $lease->get())) {
                throw new RuntimeException('Operations lease is held; never force-release it.');
            }
            $stage = RecurringIssueState::where('key', 'issue-operations:intake')->firstOrFail();
            $raw = $stage->getRawOriginal('payload');
            $payload = $stage->payload;
            $run = (string) $this->option('run');
            $files = $evidence->capture($run, $payload);
            $proof = ['run' => $run, 'state_sha256' => hash('sha256', $raw),
                'input_sha256' => $files['input']['sha256'], 'output_sha256' => $files['output']['sha256'],
                'journal_entries' => 0, 'github_mutations' => 0, 'stage_started' => false];
            if (! $this->option('apply')) {
                $this->line(json_encode(['read_only' => true] + $proof));

                return self::SUCCESS;
            }
            foreach (['state', 'input', 'output'] as $kind) {
                if (! hash_equals($proof[$kind.'_sha256'], (string) $this->option($kind.'-sha'))) {
                    throw new RuntimeException('Evidence changed since preview; no recovery applied.');
                }
            }
            DB::transaction(function () use ($stage, $raw, $payload, $run, $proof, $evidence) {
                $row = DB::table('recurring_issue_states')->where('id', $stage->id)->lockForUpdate()->first();
                if (! $row || ! hash_equals($proof['state_sha256'], hash('sha256', $row->payload))) {
                    throw new RuntimeException('Intake state changed during verification.');
                }
                $files = $evidence->capture($run, $payload);
                foreach (['input', 'output'] as $kind) {
                    if (! hash_equals($proof[$kind.'_sha256'], $files[$kind]['sha256'])) {
                        throw new RuntimeException('Retained worker files changed during verification.');
                    }
                }
                $backup = 'issue-operations-recovery:intake:'.$proof['state_sha256'];
                DB::table('recurring_issue_states')->insertOrIgnore(['key' => $backup, 'payload' => $raw,
                    'created_at' => now(), 'updated_at' => now()]);
                if (! hash_equals($proof['state_sha256'], hash('sha256', DB::table('recurring_issue_states')->where('key', $backup)->value('payload')))) {
                    throw new RuntimeException('Immutable intake backup does not match.');
                }
                RecurringIssueState::create(['key' => 'issue-intake-recovery:'.$proof['state_sha256'], 'payload' => $proof + [
                    'verified_at' => now('UTC')->toIso8601String(), 'input_raw' => $files['input']['raw'], 'output_raw' => $files['output']['raw'],
                ]]);
                $next = $payload;
                $next['status'] = 'failed';                                                                     
                $next['error'] = 'Stopped pre-intent intake reconciled; awaiting the normal scheduled pass.';
                $next['reconciled_at'] = now('UTC')->toIso8601String();
                unset($next['completed_at']);
                $stage->update(['payload' => $next]);
            });
            $this->line(json_encode(['status' => 'reconciled'] + $proof));

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Intake recovery refused: evidence, worker absence, lease and exact hashes must all match. No replay performed.');

            return self::FAILURE;
        } finally {
            if ($held) {
                $lease->release();
            }
        }
    }
}
