<?php

namespace App\Console\Commands;

use App\Services\IssueOperations\EstimateCheckpoint;
use Illuminate\Console\Command;
use Throwable;

class CheckpointIssueEstimate extends Command
{
    protected $signature = 'issues:checkpoint-estimate {--run=} {--sequence=}';

    protected $description = 'Internal stdin-only durable estimator checkpoint; never sends GitHub requests.';

    public function handle(EstimateCheckpoint $checkpoints): int
    {
        try {
            $input = fopen('php://stdin', 'r');
            $raw = stream_get_contents($input, 1_048_577);
            fclose($input);
            $this->line(json_encode($checkpoints->record((string) $this->option('run'), (int) $this->option('sequence'), $raw), JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Durable estimator checkpoint rejected; no further requests permitted.');

            return self::FAILURE;
        }
    }
}
