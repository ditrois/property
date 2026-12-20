<?php

namespace App\Console\Commands;

use App\Services\IssueOperations\IssueOperationsRunner;
use Illuminate\Console\Command;

class MaintainOrganizationIssues extends Command
{
    protected $signature = 'issues:maintain {--stage=all} {--dry-run : Read-only shadow; no GitHub or database writes}';

    protected $description = 'Run organization issue operations from the web scheduler with independent ownership gates.';

    public function handle(IssueOperationsRunner $runner): int
    {
        $result = $runner->run((string) $this->option('stage'), (bool) $this->option('dry-run'));
        $this->line(json_encode($result, JSON_UNESCAPED_SLASHES));

        return $result['status'] === 'failed' ? self::FAILURE : self::SUCCESS;
    }
}
