<?php

namespace App\Services\IssueOperations;

use App\Models\RecurringIssueState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Private, synchronous write-ahead checkpoint; no GitHub access. */
class EstimateCheckpoint
{
    /** MySQL JSON normalizes object keys; journal/list ordering still matters. */
    public static function sameJson(array $left, array $right): bool
    {
        $canonical = function (mixed $value) use (&$canonical): mixed {
            if (! is_array($value)) {
                return $value;
            }
            if (! array_is_list($value)) {
                ksort($value, SORT_STRING);
            }
            foreach ($value as &$child) {
                $child = $canonical($child);
            }

            return $value;
        };

        return json_encode($canonical($left), JSON_THROW_ON_ERROR) === json_encode($canonical($right), JSON_THROW_ON_ERROR);
    }

    public function record(string $run, int $sequence, string $raw): array
    {
        if (! preg_match('/^[a-f0-9]{32}$/D', $run) || $sequence < 1 || strlen($raw) > 1_048_576) {
            throw new RuntimeException('Invalid bounded checkpoint.');
        }
        $output = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($output) || ! in_array($output['status'] ?? null, ['processing', 'completed', 'failed', 'uncertain'], true)
            || ! is_array($output['journal'] ?? null) || ! is_array($output['state'] ?? null)
            || ! is_int($output['requests'] ?? null) || $output['requests'] < 0 || count($output['journal']) > 2000) {
            throw new RuntimeException('Invalid estimator output.');
        }
        foreach ($output['journal'] as $entry) {
            $target = $entry['target'] ?? [];
            $keys = array_keys($target);
            sort($keys);
            if (($entry['method'] ?? null) !== 'POST' || ($entry['path'] ?? null) !== '/graphql'
                || ! preg_match('/^[a-f0-9]{64}$/D', $entry['fingerprint'] ?? '')
                || ! in_array($entry['status'] ?? null, ['intent', 'confirmed', 'rejected', 'uncertain'], true)
                || $keys !== ['estimate', 'fieldId', 'itemId', 'projectId']
                || ! is_numeric($target['estimate']) || ! is_finite((float) $target['estimate']) || $target['estimate'] <= 0) {
                throw new RuntimeException('Checkpoint contains a non-estimate operation.');
            }
        }

        return DB::transaction(function () use ($run, $sequence, $raw, $output) {
            $stage = RecurringIssueState::where('key', 'issue-operations:estimate')->lockForUpdate()->firstOrFail();
            $payload = $stage->payload;
            if (($payload['status'] ?? null) !== 'processing' || ($payload['worker_id'] ?? null) !== $run
                || ($payload['checkpoint_sequence'] ?? 0) + 1 !== $sequence
                || now('UTC')->greaterThan(CarbonImmutable::parse($payload['started_at'])->addSeconds(660))) {
                throw new RuntimeException('Checkpoint worker is stale or out of sequence.');
            }
            $previous = $payload['journal'] ?? [];
            if (! self::sameJson(array_slice($output['journal'], 0, count($previous)), $previous)) {
                throw new RuntimeException('Checkpoint cannot replace journal history.');
            }
            $checkpoint = ['run' => $run, 'sequence' => $sequence, 'output_sha256' => hash('sha256', $raw), 'output' => $output];
            RecurringIssueState::updateOrCreate(['key' => 'issue-estimate-worker:'.$run], ['payload' => $checkpoint]);
            if (count($output['journal']) > count($previous)) {
                RecurringIssueState::create(['key' => 'issue-estimate-receipt:'.$run.':'.$sequence, 'payload' => $checkpoint]);
            }
            $stage->update(['payload' => array_merge($payload, $output, [
                'status' => 'processing', 'worker_status' => $output['status'],
                'checkpoint_sequence' => $sequence, 'checkpoint_at' => now('UTC')->toIso8601String(),
            ])]);

            return ['durable' => true, 'run' => $run, 'sequence' => $sequence];
        });
    }
}
