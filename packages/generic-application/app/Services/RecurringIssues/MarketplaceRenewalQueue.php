<?php

namespace App\Services\RecurringIssues;

use App\Models\RecurringIssueState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
/** Operator-observed dashboard queues, never Facebook approval or content evidence. */
class MarketplaceRenewalQueue
{
    use \App\RuntimeConfig\Generated\C_81ecbfef80e4d6fe4175aa64;
    public const VERSION = 'marketplace-renewals-dashboard-v2';
    // Use the verified profile URL, not an invented numeric Facebook seller ID.
    public const SERATUS_PROFILES = ['https://www.facebook.com/tiasa.lapendos/' => ['account' => 'Itihasa', 'chrome' => 'Seratus', 'self_url' => 'https://www.facebook.com/tiasa.lapendos/']];
    public static function supports(string $task): bool
    {
        return in_array($task, [self::TASK, self::SERATUS_TASK], true);
    }
    public function profiles(string $task = self::TASK): array
    {
        if (!self::supports($task)) {
            throw new \InvalidArgumentException('Unknown renewal task.');
        }
        return $task === self::SERATUS_TASK ? self::SERATUS_PROFILES : self::PROFILES;
    }
    private function key(string $task): string
    {
        $this->profiles($task);
        return $task === self::SERATUS_TASK ? self::KEY . '-seratus-art' : self::KEY;
    }
    public const KEY = 'marketplace-renewal-queues';
    public function manifest(string $task = self::TASK): array
    {
        $payload = RecurringIssueState::where('key', $this->key($task))->first()?->payload ?? [];
        return ['version' => self::VERSION, 'sha256' => $this->hash($payload), 'task_id' => $task, 'profiles' => $this->profiles($task), 'latest' => $payload['latest'] ?? null, 'report_count' => count($payload['reports'] ?? []), 'read_only' => true];
    }
    public function generationDecision(CarbonImmutable $due, string $task = self::TASK): array
    {
        $manifest = $this->manifest($task);
        $rows = collect($manifest['latest']['profiles'] ?? []);
        $freshZero = count($this->profiles($task)) === $rows->count();
        foreach ($this->profiles($task) as $seller => $identity) {
            $row = $rows->firstWhere('seller_id', (string) $seller);
            $at = isset($row['observed_at']) ? CarbonImmutable::parse($row['observed_at']) : null;
            $freshZero = $freshZero && $at && !$at->isFuture() && $at->gte($due) && $at->gte(CarbonImmutable::now()->subDay()) && ($row['dashboard_reloaded'] ?? false) === true && ($row['identity_verified'] ?? false) === true && ($row['remaining_count'] ?? null) === 0;
        }
        return ['version' => self::VERSION, 'create_task' => !$freshZero, 'reason' => $freshZero ? $task === self::TASK ? 'Fresh reloaded renewal queues are zero on all three mapped profiles; no issue or occurrence comment needed.' : 'Fresh reloaded Seratus renewal queue is zero; no issue or occurrence comment needed.' : 'Renew all enabled dashboard offers to zero; a nonzero, missing or stale queue check needs operator verification.', 'queue_check' => $manifest, 'no_facebook_api' => true];
    }
    public function record(array $input, string $expectedVersion, string $task = self::TASK): array
    {
        $key = $this->key($task);
        if (is_array($input['profiles'] ?? null)) {
            foreach ($input['profiles'] as &$row) {
                if (is_array($row) && is_string($row['evidence'] ?? null)) {
                    $row['evidence'] = trim($row['evidence']);
                }
            }
            unset($row);
        }
        Validator::make($input, ['profiles' => 'required|array|size:' . count($this->profiles($task)), 'profiles.*.seller_id' => 'required|string|distinct|in:' . implode(',', array_keys($this->profiles($task))), 'profiles.*.observed_at' => ['required', 'date', 'regex:/T.*(?:Z|[+-]\d{2}:\d{2})$/'], 'profiles.*.identity_verified' => 'required|accepted', 'profiles.*.dashboard_reloaded' => 'required|accepted', 'profiles.*.remaining_count' => 'required|integer|min:0|max:100000', 'profiles.*.renewed_confirmed' => 'required|integer|min:0|max:100000', 'profiles.*.unconfirmed_count' => 'required|integer|min:0|max:100000', 'profiles.*.evidence' => 'required|string|min:20|max:4000'])->validate();
        $rows = [];
        foreach ($input['profiles'] as $row) {
            $at = CarbonImmutable::parse($row['observed_at']);
            if ($at->isFuture() || $at->lt(CarbonImmutable::now()->subDay())) {
                throw ValidationException::withMessages(['renewalQueueJson' => 'Gunakan waktu observasi asli ≤24 jam; bukan timestamp baru untuk bukti lama.']);
            }
            $rows[] = ['seller_id' => $row['seller_id'], 'observed_at' => $at->utc()->toIso8601ZuluString(), 'identity_verified' => true, 'dashboard_reloaded' => true, 'remaining_count' => (int) $row['remaining_count'], 'renewed_confirmed' => (int) $row['renewed_confirmed'], 'unconfirmed_count' => (int) $row['unconfirmed_count'], 'evidence' => trim($row['evidence'])];
        }
        usort($rows, fn($a, $b) => strcmp($a['seller_id'], $b['seller_id']));
        $report = ['profiles' => $rows];
        $report['sha256'] = $this->hash($report);
        $lock = Cache::lock('recurring-ledger:' . $key, 30);
        if (!$lock->get()) {
            throw ValidationException::withMessages(['renewalQueueJson' => 'Queue receipt sedang disimpan; muat ulang dan baca balik sebelum retry.']);
        }
        try {
            return DB::transaction(function () use ($report, $expectedVersion, $task, $key) {
                $state = RecurringIssueState::where('key', $key)->lockForUpdate()->first();
                $payload = $state?->payload ?? [];
                // A lost response is safe to read back, not another history entry.
                if (($payload['latest']['sha256'] ?? null) === $report['sha256']) {
                    return $this->manifest($task);
                }
                if ($this->hash($payload) !== $expectedVersion) {
                    throw ValidationException::withMessages(['renewalQueueJson' => 'Receipt berubah; muat ulang agar histori tidak tertimpa.']);
                }
                foreach ($report['profiles'] as $row) {
                    $previous = collect($payload['latest']['profiles'] ?? [])->firstWhere('seller_id', $row['seller_id']);
                    if ($previous && CarbonImmutable::parse($row['observed_at'])->lte(CarbonImmutable::parse($previous['observed_at']))) {
                        throw ValidationException::withMessages(['renewalQueueJson' => 'Observasi lama/tanggal sama tidak boleh menimpa receipt yang lebih baru.']);
                    }
                }
                $report['recorded_at'] = CarbonImmutable::now('UTC')->toIso8601ZuluString();
                $payload['reports'][] = $report;
                $payload['latest'] = $report;
                $payload['version'] = self::VERSION;
                RecurringIssueState::updateOrCreate(['key' => $key], ['payload' => $payload]);
                $saved = $this->manifest($task);
                if (($saved['latest']['sha256'] ?? null) !== $report['sha256']) {
                    throw new \RuntimeException('Renewal queue readback differs; do not retry without reconciliation.');
                }
                return $saved;
            });
        } finally {
            $lock->release();
        }
    }
    private function hash(array $payload): string
    {
        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }
}
