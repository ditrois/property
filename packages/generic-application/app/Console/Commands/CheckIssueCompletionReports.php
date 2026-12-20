<?php

namespace App\Console\Commands;

use App\Services\IssueCompletion\CompletionReportGuard;
use Illuminate\Console\Command;

class CheckIssueCompletionReports extends Command
{
    protected $signature = 'issues:check-completion-reports {--dry-run : Preview only; no GitHub or database writes}';

    protected $description = 'Check new completed Property issues for human reports using the hourly web scheduler.';

    public function handle(CompletionReportGuard $guard): int
    {
        $result = $guard->run((bool) $this->option('dry-run'));
        $this->line(json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $result['status'] === 'failed' ? self::FAILURE : self::SUCCESS;
    }
}
