<?php

namespace App\Services\IssueOperations;

use Carbon\CarbonImmutable;
use RuntimeException;

/** Only the initial, pre-intent checkpoint can establish a zero-write recovery. */
class IntakeRecoveryEvidence
{
    public function assertNoWorker(): void
    {
        if (PHP_OS_FAMILY !== 'Linux' || ! is_readable('/proc/self/cmdline')) {
            throw new RuntimeException('Worker absence cannot be established on this host.');
        }
        $paths = glob('/proc/[0-9]*/cmdline');
        if (! $paths) {
            throw new RuntimeException('Process enumeration is unavailable.');
        }
        foreach ($paths as $path) {
            // Do not silently skip a running process whose command line cannot be read.
            $raw = @file_get_contents($path);
            if ($raw === false && file_exists($path)) {
                throw new RuntimeException('Process visibility is incomplete.');
            }
            if (is_string($raw) && str_contains($raw, '/resources/issue-operations/run.mjs')) {
                throw new RuntimeException('An issue worker is still running.');
            }
        }
    }

    public function capture(string $run, array $payload): array
    {
        $this->assertNoWorker();
        if (! preg_match('/^[a-f0-9]{32}$/D', $run)
            || ! in_array($payload['status'] ?? null, ['processing', 'interrupted'], true)
            || isset($payload['worker_id']) || ($payload['journal'] ?? null) !== []
            || empty($payload['started_at'])
            || CarbonImmutable::parse($payload['started_at'])->addSeconds(7200)->isFuture()) {
            throw new RuntimeException('Not an expired legacy intake with an empty database journal.');
        }
        $directory = storage_path('app/private/issue-operations/'.$run);
        if (is_link($directory) || ! is_dir($directory) || file_exists($directory.'/output.json.tmp')
            || is_link($directory.'/output.json.tmp')) {
            throw new RuntimeException('Retained worker directory is missing or has an unfinished checkpoint.');
        }
        $files = [];
        foreach (['input', 'output'] as $name) {
            $path = $directory.'/'.$name.'.json';
            clearstatcache(true, $path);
            if (is_link($path) || ! is_file($path) || filesize($path) > 1_048_576) {
                throw new RuntimeException('Retained checkpoint is missing, oversized or linked.');
            }
            $raw = file_get_contents($path);
            $files[$name] = ['raw' => $raw, 'sha256' => hash('sha256', $raw),
                'data' => json_decode($raw, true, flags: JSON_THROW_ON_ERROR), 'mtime' => filemtime($path)];
        }
        $input = $files['input']['data'];
        $output = $files['output']['data'];
        $expectedInputKeys = ['activation', 'dry_run', 'now', 'resume', 'stage', 'state'];
        $inputKeys = array_keys($input);
        sort($inputKeys);
        $started = CarbonImmutable::parse($payload['started_at']);
        $activation = config('issue_operations.starts_at');
        if (! config('issue_operations.enabled') || ! is_string($activation)
            || $inputKeys !== $expectedInputKeys || $input['stage'] !== 'intake' || $input['dry_run'] !== false
            || $input['resume'] !== [] || ! is_array($input['state'])
            || ! CarbonImmutable::parse($input['now'])->equalTo($started)
            || ! CarbonImmutable::parse($input['activation'])->equalTo(CarbonImmutable::parse($activation))
            || ! EstimateCheckpoint::sameJson($input['state'], $payload['state'] ?? [])
            || ! EstimateCheckpoint::sameJson($output, [
                'state' => $input['state'], 'journal' => [], 'status' => 'processing', 'requests' => 0, 'failures' => 0,
            ])) {
            throw new RuntimeException('Evidence is not the matching initial pre-intent intake checkpoint.');
        }
        foreach ($files as $file) {
            if ($file['mtime'] < $started->timestamp || $file['mtime'] > $started->addSeconds(660)->timestamp) {
                throw new RuntimeException('Retained checkpoint timestamps do not match the stopped worker.');
            }
        }

        return $files;
    }
}
