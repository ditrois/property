<?php

namespace App\Console\Commands;

use App\Models\RecurringIssueRun;
use App\Models\RecurringIssueState;
use App\Services\RecurringIssues\RecurringIssueRunner;
use App\Services\RecurringIssues\RecurringNodePlanner;
use App\Services\RecurringIssues\RecurringSchedule;
use App\Services\RecurringIssues\RecurringTaskCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

class RunRecurringIssues extends Command
{
    protected $signature = 'recurring-issues:run {--task= : Limit to one catalog task ID} {--dry-run : Read/preview only; no issues or database writes} {--list : List catalog without API calls} {--status : Show the last 100 execution records}';

    protected $description = 'Run due organization issue tasks with durable occurrence tracking and duplicate guards.';

    public function handle(RecurringTaskCatalog $catalog, RecurringSchedule $schedule, RecurringIssueRunner $runner, RecurringNodePlanner $planners): int
    {
        if ($this->option('status')) {
            $this->table(['ID', 'Task', 'Scope', 'Due UTC', 'Status', 'Attempts', 'Issue', 'Error'], RecurringIssueRun::latest('updated_at')->limit(100)->get()->map(fn ($run) => [
                $run->id, $run->task_id, $run->scope, $run->occurrence_at->toIso8601String(), $run->status, $run->attempts, $run->issue_url, $run->last_error,
            ]));

            return self::SUCCESS;
        }

        $tasks = $catalog->all();
        if ($this->option('task')) {
            $tasks = array_values(array_filter($tasks, fn ($task) => $task['id'] === $this->option('task')));
            if ($tasks === []) {
                $this->error('Unknown catalog task ID.');

                return self::FAILURE;
            }
        }
        if ($this->option('list')) {
            $this->table(['Task', 'Repository', 'UTC schedules', 'Kind', 'Enabled'], array_map(fn ($task) => [
                $task['id'], $task['repository'], implode('; ', $task['schedules']), $task['kind'], ($task['enabled'] ?? true) ? 'yes' : 'no',
            ], $tasks));

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        if (! $dryRun && ! config('recurring_issues.enabled')) {
            $this->info('Recurring issue automation is disabled; no work performed.');

            return self::SUCCESS;
        }
        $now = CarbonImmutable::now('UTC');
        $startsAt = config('recurring_issues.starts_at');
        if (! $dryRun && (! is_string($startsAt) || trim($startsAt) === '')) {
            $this->error('Set an explicit RECURRING_ISSUES_STARTS_AT after Actions cutover; no issues created.');

            return self::FAILURE;
        }
        try {
            $startsAt = $startsAt ? CarbonImmutable::parse($startsAt, 'UTC')->utc() : $now->subYear();
        } catch (Throwable) {
            $this->error('Invalid recurring issue cutover timestamp.');

            return self::FAILURE;
        }

        if (! $dryRun) {
            RecurringIssueState::updateOrCreate(['key' => 'scheduler-heartbeat'], ['payload' => ['last_tick_utc' => $now->toIso8601String()]]);
        }

        $failed = false;
        foreach ($tasks as $task) {
            if (($task['enabled'] ?? true) === false) {
                continue;
            }
            try {
                $due = $schedule->latestDue($task, $now, $startsAt);
                if ($due === null) {
                    continue;
                }
                $results = $task['kind'] === 'node-planner'
                    ? $planners->run($task, $due, $dryRun)
                    : $runner->run($task, $due, $dryRun);
                foreach ($results as $result) {
                    $this->line(json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                    $failed = $failed || ($result['status'] === 'failed');
                }
            } catch (Throwable $error) {
                $failed = true;
                $this->error($task['id'].': '.$error->getMessage());
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
