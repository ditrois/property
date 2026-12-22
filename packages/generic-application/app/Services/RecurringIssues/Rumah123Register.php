<?php

namespace App\Services\RecurringIssues;

use App\Models\Property;
use App\Models\RecurringIssueState;
use Carbon\CarbonImmutable;
use RuntimeException;
/** Evidence register only: importing an observation never edits an ad or a property. */
class Rumah123Register
{
    public const KEY = 'rumah123-inventory';
    public const VERSION = 'rumah123-register-v1';
    public const EVIDENCE_GUARD = 'rumah123-hold-and-fresh-evidence-v1';
    public const REVIEW_VERSION = Rumah123TitlePriceSync::VERSION;
    /** Priorities are historical review hints, never authorization to change an ad. */
    public function reviewWorklist(array $manifest, bool $details = true): array
    {
        return app(Rumah123TitlePriceSync::class)->worklist($manifest, $details);
    }
    public function version(array $payload): string
    {
        return hash('sha256', json_encode($this->canonical($payload), JSON_THROW_ON_ERROR));
    }
    /** MySQL JSON may reorder object keys; list order still carries evidence chronology. */
    private function canonical(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value);
        }
        return array_map(fn($item) => $this->canonical($item), $value);
    }
    private function containsEvidence(array $history, array $entry): bool
    {
        $fingerprint = $this->version($entry);
        return collect($history)->contains(fn($old) => $this->version($old) === $fingerprint);
    }
    private function require(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }
    private function timestamp(mixed $value): string
    {
        $this->require(is_string($value) && preg_match('/(Z|[+-]\d\d:\d\d)$/', $value), 'Timestamp requires an explicit timezone.');
        $date = CarbonImmutable::parse($value);
        $this->require(!$date->isFuture(), 'Future evidence is not accepted.');
        return $date->utc()->toIso8601String();
    }
    public function evidenceTimestamp(mixed $value): string
    {
        return $this->timestamp($value);
    }
    public function adEvidenceUrl(mixed $url, string $ad): void
    {
        $this->evidence([$url]);
        $this->require(in_array(parse_url($url, PHP_URL_HOST), ['www.rumah123.com', 'rumah123.com'], true) && preg_match('/(?<![a-z0-9])' . preg_quote($ad, '/') . '(?![a-z0-9])/i', parse_url($url, PHP_URL_PATH) ?? ''), 'Readback URL must identify the exact Rumah123 ad.');
    }
    private function evidence(mixed $urls): array
    {
        $this->require(is_array($urls) && count($urls) > 0 && count($urls) <= 20, 'Evidence URLs are required.');
        foreach ($urls as $url) {
            $parts = is_string($url) ? parse_url($url) : false;
            $this->require($parts && ($parts['scheme'] ?? '') === 'https' && in_array($parts['host'] ?? '', ['www.rumah123.com', 'rumah123.com', 'github.com', \App\Support\RuntimePolicy::text('extension.texts.T_d892d164118136f089054da3'), 'docs.google.com'], true) && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['query']) && !isset($parts['port']), 'Use clean evidence URLs, never signed links or credentials.');
        }
        return array_values(array_unique($urls));
    }
    public function merge(array $old, array $input): array
    {
        $this->require(($input['version'] ?? null) === 1, 'Unsupported import version.');
        $this->require((string) ($input['agent_id'] ?? '') === (string) config('rumah123.portal_account_id') && ($input['agent_name'] ?? '') === config('rumah123.portal_account_name'), 'Exact configured Rumah123 agent is required.');
        $this->require(is_array($input['listings'] ?? null) && count($input['listings']) > 0 && count($input['listings']) <= 2000, 'Supply 1–2000 exact ad observations.');
        $rows = $old['listings'] ?? [];
        $seen = [];
        foreach ($input['listings'] as $row) {
            $ad = $row['ad_id'] ?? '';
            $this->require(is_string($ad) && preg_match('/^[a-z]{3}\d{5,}$/', $ad), 'Invalid exact ad ID.');
            $key = $input['agent_id'] . ':' . $ad;
            $this->require(!isset($seen[$key]), 'Duplicate agent/ad key in import.');
            $seen[$key] = true;
            $previous = $rows[$key] ?? [];
            $observed = $this->timestamp($row['observed_at'] ?? null);
            $this->require(!isset($previous['observed_at']) || $observed >= $previous['observed_at'], 'Stale observation cannot replace newer status.');
            $status = $row['status'] ?? '';
            $this->require(in_array($status, ['tayang', 'tunda', 'sold', 'draft', 'unavailable', 'unknown'], true), 'Use an explicitly observed status.');
            $clean = ['agent_id' => (string) $input['agent_id'], 'agent_name' => $input['agent_name'], 'ad_id' => $ad, 'status' => $status, 'observed_at' => $observed, 'evidence_urls' => $this->evidence($row['evidence_urls'] ?? null)];
            if (array_key_exists('renewal_hold', $row)) {
                $hold = $row['renewal_hold'];
                $this->require(is_string($hold) && mb_strlen(trim($hold)) >= 10 && mb_strlen($hold) <= 4000, 'Renewal hold needs its exact reason (10–4000 characters); blank/null/false cannot clear a hold.');
                $at = $this->timestamp($row['renewal_hold_recorded_at'] ?? $row['observed_at']);
                $this->require($at <= $observed && $at >= ($previous['renewal_hold_recorded_at'] ?? ''), 'Stale/future renewal hold is not accepted.');
                $clean['renewal_hold'] = trim($hold);
                $clean['renewal_hold_recorded_at'] = $at;
                $holds = $previous['renewal_hold_history'] ?? [];
                if (!empty($previous['renewal_hold']) && $holds === []) {
                    // Preserve an older hold even when it predates structured
                    // receipts. Null is honest: do not invent its original date.
                    $holds[] = ['reason' => $previous['renewal_hold'], 'recorded_at' => $previous['renewal_hold_recorded_at'] ?? null, 'basis' => 'Preserved existing hold; original evidence unchanged.'];
                }
                $entry = ['reason' => $clean['renewal_hold'], 'recorded_at' => $at, 'evidence_urls' => $clean['evidence_urls']];
                if (!$this->containsEvidence($holds, $entry)) {
                    $holds[] = $entry;
                }
                $clean['renewal_hold_history'] = $holds;
            }
            // A newly imported hold must gate results in THIS import too, not
            // just the next request. Absence never releases a previous hold.
            $guardedPrevious = array_replace($previous, array_intersect_key($clean, array_flip(['renewal_hold', 'renewal_hold_recorded_at', 'renewal_hold_history'])));
            if (isset($row['title_observed_at'])) {
                $clean['title_observed_at'] = $this->timestamp($row['title_observed_at']);
            }
            foreach (['title', 'price_text', 'transaction_type', 'location_text', 'land_area_m2', 'building_area_m2', 'display_date', 'upload_batch_id'] as $field) {
                if (isset($row[$field])) {
                    $this->require(is_scalar($row[$field]) && mb_strlen((string) $row[$field]) <= 2000, 'Invalid observation field: ' . $field);
                    $clean[$field] = (string) $row[$field];
                }
            }
            foreach (['public_url', 'editor_url'] as $field) {
                if (!empty($row[$field])) {
                    $this->evidence([$row[$field]]);
                    $this->require(in_array(parse_url($row[$field], PHP_URL_HOST), ['www.rumah123.com', 'rumah123.com'], true) && str_contains(parse_url($row[$field], PHP_URL_PATH) ?? '', $ad), 'Ad URL must contain its exact Rumah123 ID.');
                    $clean[$field] = $row[$field];
                }
            }
            if (isset($row['mapping'])) {
                $mapping = $row['mapping'];
                $id = $mapping['property_id'] ?? null;
                $this->require(is_int($id) && $id > 0 && Property::withTrashed()->whereKey($id)->exists(), 'Mapped property does not exist.');
                $this->require(!isset($previous['mapping']) || $previous['mapping']['property_id'] === $id, 'Conflicting mapping: preserve the prior identity and investigate.');
                $verified = $this->timestamp($mapping['verified_at'] ?? null);
                $this->require(!isset($previous['mapping']) || $verified >= $previous['mapping']['verified_at'], 'Stale mapping cannot replace newer evidence.');
                $this->require($verified <= $observed && is_string($mapping['basis'] ?? null) && mb_strlen($mapping['basis']) >= 20 && mb_strlen($mapping['basis']) <= 4000, 'Mapping requires dated, specific identity evidence.');
                $clean['mapping'] = ['property_id' => $id, 'verified_at' => $verified, 'basis' => $mapping['basis'], 'evidence_urls' => $this->evidence($mapping['evidence_urls'] ?? null)];
            }
            if (isset($row['exceptions'])) {
                $this->require(is_array($row['exceptions']) && count($row['exceptions']) <= 20, 'Invalid exceptions.');
                $clean['exceptions'] = [];
                foreach ($row['exceptions'] as $exception) {
                    $this->require(is_string($exception['note'] ?? null) && mb_strlen($exception['note']) >= 10 && mb_strlen($exception['note']) <= 4000, 'Exception needs its exact scope.');
                    $clean['exceptions'][] = ['note' => $exception['note'], 'recorded_at' => $this->timestamp($exception['recorded_at'] ?? null), 'evidence_urls' => $this->evidence($exception['evidence_urls'] ?? null)];
                }
            }
            if (isset($row['reactivation_preflight'])) {
                $this->require($status === 'tunda', 'Save paused corrections while the exact ad is still Tunda.');
                $property = Property::withTrashed()->find($previous['mapping']['property_id'] ?? null);
                $clean['reactivation_preflight'] = app(Rumah123TitlePriceSync::class)->verifiedPausedPreflight($guardedPrevious, $row['reactivation_preflight'], $property, $observed);
            }
            if (isset($row['renewal_result'])) {
                $this->require(isset($previous['mapping']), 'Renewal requires an existing exact mapped ad.');
                $property = Property::withTrashed()->find($previous['mapping']['property_id']);
                $clean['renewal_result'] = app(Rumah123Renewal::class)->verifiedResult($guardedPrevious, $row['renewal_result'], $property, $observed, $status, isset($row['title_price_result']));
            }
            if (isset($row['title_price_result'])) {
                $this->require($status === 'tayang', 'Title/price readback must be Tayang.');
                $property = Property::withTrashed()->find($previous['mapping']['property_id'] ?? null);
                $clean['title_price_baseline'] = app(Rumah123TitlePriceSync::class)->verifiedResult($previous, $row['title_price_result'], $property, $observed, ($clean['renewal_result']['action'] ?? null) === 'reactivated');
                $clean['title'] = $clean['title_price_baseline']['readbacks']['owner']['title'];
                $clean['price_text'] = $clean['title_price_baseline']['readbacks']['owner']['price_text'];
                $clean['title_observed_at'] = $clean['title_price_baseline']['recorded_at'];
            }
            $history = $previous['observations'] ?? [];
            // Idempotent re-import; absent fields do not erase previous verified evidence.
            $observation = $clean;
            if (!$this->containsEvidence($history, $observation)) {
                $history[] = $observation;
            }
            $merged = array_replace($previous, $clean);
            $merged['exceptions'] = array_values(array_unique(array_merge($previous['exceptions'] ?? [], $clean['exceptions'] ?? []), SORT_REGULAR));
            $merged['observations'] = $history;
            if (isset($clean['reactivation_preflight'])) {
                $preflights = $previous['reactivation_preflight_history'] ?? [];
                if (!$this->containsEvidence($preflights, $clean['reactivation_preflight'])) {
                    $preflights[] = $clean['reactivation_preflight'];
                }
                $merged['reactivation_preflight_history'] = $preflights;
            }
            if (isset($clean['renewal_result'])) {
                $renewals = $previous['renewal_history'] ?? [];
                if (!$this->containsEvidence($renewals, $clean['renewal_result'])) {
                    $renewals[] = $clean['renewal_result'];
                }
                $merged['renewal_history'] = $renewals;
            }
            if (isset($clean['title_price_baseline'])) {
                $baselineHistory = $previous['title_price_history'] ?? [];
                if (!$this->containsEvidence($baselineHistory, $clean['title_price_baseline'])) {
                    $baselineHistory[] = $clean['title_price_baseline'];
                }
                $merged['title_price_history'] = $baselineHistory;
            }
            $rows[$key] = $merged;
        }
        ksort($rows);
        $new = array_replace($old, ['version' => self::VERSION, 'listings' => $rows]);
        if (isset($input['renewal_coverage'])) {
            $new['renewal_coverage'] = app(Rumah123Renewal::class)->coverage($old, $input['renewal_coverage'], $input['listings']);
            $history = $old['renewal_coverage_history'] ?? [];
            if (!$this->containsEvidence($history, $new['renewal_coverage'])) {
                $history[] = $new['renewal_coverage'];
            }
            $new['renewal_coverage_history'] = $history;
        }
        if (isset($input['coverage'])) {
            $coverage = $input['coverage'];
            $at = $this->timestamp($coverage['observed_at'] ?? null);
            $this->require(!isset($old['coverage']['observed_at']) || $at >= $old['coverage']['observed_at'], 'Stale coverage.');
            $counts = [];
            foreach (['tayang', 'tunda'] as $status) {
                $count = $coverage['counts'][$status] ?? null;
                $actual = count(array_filter($input['listings'], fn($r) => $r['status'] === $status));
                $this->require(is_int($count) && $count === $actual, 'Coverage must match every unique owner card in this import.');
                $counts[$status] = $count;
            }
            $new['coverage'] = ['agent_id' => (string) $input['agent_id'], 'observed_at' => $at, 'counts' => $counts, 'scope' => 'Owner Tayang/Tunda cards only; not full editor, public visibility, sold-history or source verification.', 'evidence_urls' => $this->evidence($coverage['evidence_urls'] ?? null)];
            $history = $old['coverage_history'] ?? [];
            if (!$this->containsEvidence($history, $new['coverage'])) {
                $history[] = $new['coverage'];
            }
            $new['coverage_history'] = $history;
        }
        return $new;
    }
    public function manifest(?array $payload = null): array
    {
        $payload ??= RecurringIssueState::where('key', self::KEY)->first()?->payload ?? [];
        $properties = Property::withTrashed()->with('marketplaceCode')->whereIn('id', collect($payload['listings'] ?? [])->pluck('mapping.property_id')->filter()->unique())->get()->keyBy('id');
        $rows = [];
        foreach ($payload['listings'] ?? [] as $key => $row) {
            $property = $properties->get($row['mapping']['property_id'] ?? null);
            $source = $property ? app(MarketplaceAuditRegister::class)->currentSnapshot($property) : null;
            $rows[] = array_replace($row, ['key' => $key, 'mapping_status' => isset($row['mapping']) ? 'historically_verified' : 'unmatched', 'canonical_now' => $property ? ['property_id' => $property->id, 'code' => $property->marketplaceCode?->code, 'url' => route('properties.show', $property), 'status' => $property->status, 'deleted' => $property->trashed(), 'snapshot' => $source, 'hash' => app(MarketplaceAuditRegister::class)->hash($source), 'title_price_source' => app(Rumah123TitlePriceSync::class)->source($property), 'legacy_transaction_type_anchor' => $property->rumah123_type_anchor, 'title_price_changed_at' => $property->rumah123_title_price_changed_at?->utc()->toIso8601String()] : null, 'requires_live_owner_and_public_readback' => true, 'requires_source_recheck' => true]);
        }
        return ['version' => self::VERSION, 'evidence_guard' => self::EVIDENCE_GUARD, 'register_version' => $this->version($payload), 'read_only' => true, 'generated_at' => now()->toIso8601String(), 'coverage' => $payload['coverage'] ?? null, 'renewal_coverage' => $payload['renewal_coverage'] ?? null, 'renewal_coverage_history' => $payload['renewal_coverage_history'] ?? [], 'coverage_history' => $payload['coverage_history'] ?? [], 'listings' => $rows, 'title_price_policy' => $payload['title_price_policy'] ?? null, 'sheet' => ['spreadsheet_id' => '1wNXuTI8kLYtqnsXNN9hhJdKefFhxIYBwJLLYv1fT6M8', 'tab' => 'Rumah123', 'key' => 'agent_id + ad_id', 'mode' => 'reviewed projection, not automatic bidirectional sync'], 'rules' => ['No inferred approval, publication, deletion or source marker.', 'Absence retains history; it is not Sold.', 'Current source hash is read-only context, not a verified historical baseline.', 'Owner-accepted title/price baseline is a change detector, not full ad verification.', 'No Facebook price scaling or upload caps apply to Rumah123.']];
    }
}
