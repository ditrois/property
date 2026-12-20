<?php

namespace App\Console\Commands;

use App\Filament\Resources\TugasLengkapiLelang\TugasLengkapiLelangResource;
use App\Services\GitHubIssueCreator;
use Illuminate\Console\Command;

class CreateAuctionLotCompletionIssue extends Command
{
    private const LABEL = 'auction-lot-completion';

    protected $signature = 'auction-lots:create-completion-issue';

    protected $description = 'Create the daily auction-lot completion issue when the dashboard queue is not empty.';

    public function handle(GitHubIssueCreator $github): int
    {
        $pendingCount = TugasLengkapiLelangResource::incompleteQuery()->count();

        if ($pendingCount === 0) {
            $this->info('Skipped: the auction-lot completion queue is empty.');

            return self::SUCCESS;
        }

        $hasOpenIssue = $github->hasOpenIssueWithLabel(self::LABEL);

        if ($hasOpenIssue === null) {
            $this->error('Skipped: GitHub could not be checked safely, so no issue was created.');

            return self::FAILURE;
        }

        if ($hasOpenIssue) {
            $this->info('Skipped: a previous auction-lot completion issue is still open.');

            return self::SUCCESS;
        }

        $date = now()->timezone('Asia/Makassar')->format('Y-m-d');
        $url = $github->create(
            title: "Lengkapi data lot lelang sampai tugas kosong — {$date}",
            body: $this->issueBody(),
            labels: [self::LABEL, 'daily-task'],
            assignees: \App\Support\RuntimePolicy::strings('lists.setting_0001'),
        );

        if ($url === null) {
            $this->error('Failed to create the auction-lot completion issue.');

            return self::FAILURE;
        }

        $this->info("Created {$url} for {$pendingCount} incomplete auction lots.");

        return self::SUCCESS;
    }

    private function issueBody(): string
    {
        return \App\Support\RuntimePolicy::text('texts.setting_0516');
    }
}
