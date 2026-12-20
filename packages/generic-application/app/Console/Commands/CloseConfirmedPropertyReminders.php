<?php

namespace App\Console\Commands;

use App\Models\PropertyStatusReminderIssue;
use App\Services\IssueOperations\PropertyTrackerIdentity;
use App\Services\PropertyReminderCompletion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class CloseConfirmedPropertyReminders extends Command
{
    protected $signature = 'property:close-confirmed-reminders {--issue= : Inspect one reminder issue number} {--dry-run : Read only; no database or GitHub writes}';

    protected $description = 'Close reminder issues only after every original member has a dashboard status confirmation.';

    public function handle(PropertyReminderCompletion $completion): int
    {
        if ($this->option('issue') !== null && ! preg_match('/^[1-9][0-9]*$/', (string) $this->option('issue'))) {
            $this->error('Invalid issue number.');

            return self::FAILURE;
        }
        $lock = Cache::lock('property:close-confirmed-reminders', 3600);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        try {
            $urls = PropertyStatusReminderIssue::whereNotIn('status', ['closed', 'external_closed'])->pluck('issue_url')
                ->merge(DB::table('property_status_expiry_notices')->distinct()->pluck('issue_url'))->unique();
            if ($this->option('issue')) {
                $urls = $urls->filter(fn ($url) => PropertyTrackerIdentity::storedNumber($url, PropertyTrackerIdentity::LEGACY_REPOSITORY)
                    === (int) $this->option('issue'));
            }
            $failed = false;
            foreach ($urls as $url) {
                try {
                    $result = $completion->inspect($url, (bool) $this->option('dry-run'));
                    $this->info(($this->option('dry-run') ? '[dry-run] ' : '').$url.': '.$result);
                    $failed = $failed || $result === 'needs_reconciliation';
                } catch (Throwable $exception) {
                    report($exception);
                    if (! $this->option('dry-run')) {
                        PropertyStatusReminderIssue::where('issue_url', $url)->update(['last_error' => $exception->getMessage()]);
                    }
                    $this->error($url.': '.$exception->getMessage());
                    $failed = true;
                }
            }

            return $failed ? self::FAILURE : self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
