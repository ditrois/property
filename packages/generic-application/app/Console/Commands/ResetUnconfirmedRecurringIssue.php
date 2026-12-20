<?php

namespace App\Console\Commands;

use App\Models\RecurringIssueRun;
use App\Services\RecurringIssues\RecurringGitHubClient;
use App\Services\RecurringIssues\RecurringNodePlanner;
use App\Services\RecurringIssues\RecurringTaskCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

                                                                                     
class ResetUnconfirmedRecurringIssue extends Command
{
    protected $signature = 'recurring-issues:reset-unconfirmed {run : Execution ID from the database ledger} {--confirm-no-issue : I manually checked GitHub and explicitly authorize another creation attempt}';

    protected $description = 'Safely inspect/reconcile an unconfirmed POST and optionally unlock it after explicit operator verification.';

    public function handle(RecurringTaskCatalog $catalog, RecurringGitHubClient $github, RecurringNodePlanner $planners): int
    {
        $id = (string) $this->argument('run');
        if (! ctype_digit($id) || (int) $id < 1) {
            $this->error('A positive execution ID is required.');

            return self::FAILURE;
        }
        $run = RecurringIssueRun::find((int) $id);
        if (! $run || ! in_array($run->status, ['failed', 'processing'], true) || $run->post_attempted_at === null) {
            $this->error('Only a failed/processing execution with an unconfirmed POST can be recovered.');

            return self::FAILURE;
        }
        $task = collect($catalog->all())->firstWhere('id', $run->task_id);
        if (! $task || RecurringGitHubClient::historyRepository($task['repository']) !== RecurringGitHubClient::historyRepository($run->repository)) {
            $this->error('Execution does not match a current catalog task and repository.');

            return self::FAILURE;
        }
        $this->line('Execution '.$run->id.': '.$run->task_id.' / '.$run->scope.' / '.$run->occurrence_at->toIso8601ZuluString());
        if (! $this->option('confirm-no-issue')) {
            $this->error('No changes made. Manually verify GitHub first, then supply --confirm-no-issue to explicitly authorize recovery.');

            return self::FAILURE;
        }
        if ($run->post_attempted_at->greaterThan(CarbonImmutable::now('UTC')->subMinutes(10))) {
            $this->error('No changes made. Wait at least 10 minutes after the original POST before operator recovery.');

            return self::FAILURE;
        }

        $lockKey = $task['kind'] === 'node-planner'
            ? 'recurring-ledger:'.$planners->ledgerKey($task)
            : 'recurring-issues:'.hash('sha256', $task['id']);
        $lock = Cache::lock($lockKey, 3600);
        if (! $lock->get()) {
            $this->error('Task is currently locked; no changes made.');

            return self::FAILURE;
        }
        try {
            $issues = $github->issues($run->repository, 'all', true);
            $occurrence = $run->occurrence_at->utc()->format('Y-m-d\TH:i:s\Z');
            $marker = $task['kind'] === 'node-planner'
                ? '<!-- recurring-planner task='.$task['id'].' scope='.$run->scope.' occurrence='.$occurrence.' -->'
                : '<!-- recurring-issue task='.rawurlencode($task['id']).' scope='.rawurlencode($run->scope).' occurrence='.$occurrence.' -->';
            $matches = collect($issues)->filter(fn ($issue) => str_contains($issue['body'] ?? '', $marker));
            if ($matches->count() > 1) {
                throw new \RuntimeException('Multiple issues match the occurrence marker; no recovery performed.');
            }
            $existing = $matches->first();
            $issueUrl = $existing ? $github->issueUrl($run->repository, $existing['number']) : null;
            $changed = DB::transaction(function () use ($run, $issueUrl, $task, $planners): int {
                                                                               
                                                                           
                $query = RecurringIssueRun::query()->whereKey($run->id)->whereIn('status', ['failed', 'processing'])
                    ->where('post_attempted_at', $run->getRawOriginal('post_attempted_at'))
                    ->where('updated_at', $run->getRawOriginal('updated_at'));
                if ($issueUrl !== null) {
                    $updated = $query->update([
                        'status' => 'created', 'issue_url' => $issueUrl,
                        'last_error' => null, 'next_retry_at' => null,
                    ]);
                    if ($updated === 1 && $task['kind'] === 'node-planner') {
                        $planners->resolveIssueLink($task, $run, $issueUrl);
                    }

                    return $updated;
                }

                $updated = $query->update([
                    'status' => 'failed', 'post_attempted_at' => null,
                    'last_error' => 'Operator explicitly confirmed no issue exists and authorized a new attempt.',
                    'next_retry_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s'),
                ]);
                if ($updated === 1) {
                    RecurringIssueRun::query()->where('task_id', $run->task_id)->where('occurrence_at', $run->getRawOriginal('occurrence_at'))
                        ->whereIn('scope', ['_task', '_planner'])->whereIn('status', ['failed', 'processing'])
                        ->update(['next_retry_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s')]);
                }

                return $updated;
            });
            if ($changed !== 1) {
                $this->error('Execution changed during verification; no recovery performed. Inspect its latest state.');

                return self::FAILURE;
            }
            if ($issueUrl !== null) {
                $this->warn('Existing issue found and reconciled: '.$issueUrl);
                $this->error('POST protection was not cleared. No second issue may be created.');

                return self::FAILURE;
            }
            $this->warn('A missing API result is not proof that an issue does not exist. Recovery relies on your explicit manual verification.');
            $this->info('Execution unlocked for the normal scheduler to retry. This command created or edited no GitHub issue.');

            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->error('Recovery failed closed: '.$error->getMessage());

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
