<?php

namespace App\Services\RecurringIssues;

use App\Models\Property;
use Carbon\CarbonImmutable;
use RuntimeException;

/** Operator worklist/receipts, never a server-side Rumah123 writer. */
class Rumah123Renewal
{
    public const VERSION = 'rumah123-expiry-reactivation-v1';

    public const RECEIPT_GUARD = 'rumah123-current-pause-cycle-v1';

    public function previouslyPublished(array $row): bool
    {
        return ($row['status'] ?? null) === 'tayang'
            || collect($row['observations'] ?? [])->contains(fn ($o) => ($o['status'] ?? null) === 'tayang')
            || (! empty($row['display_date']) && preg_match('/\bTayang\b.*\d/i', $row['display_date']));
    }

    public function worklist(array $manifest, bool $details = true): array
    {
        $rows = [];
        $counts = [];
        foreach ($manifest['listings'] as $row) {
            $source = $row['canonical_now'] ?? null;
            $setting = $row['renewal_result'] ?? null;
            $titlePrice = app(Rumah123TitlePriceSync::class);
            $queue = match (true) {
                ! $source || $source['deleted'] || $source['status'] !== 'Published' => 'preserved_nonpublished_or_unmapped',
                ! empty($row['renewal_hold']) => 'preserved_renewal_hold',
                $row['status'] === 'tunda' && $this->previouslyPublished($row)
                    && ! $titlePrice->reactivationReady($row, $source['title_price_source']) => 'prepare_title_price_before_reactivation',
                $row['status'] === 'tunda' && $this->previouslyPublished($row) => 'reactivate_existing',
                $row['status'] !== 'tayang' => 'preserved_draft_or_unknown',
                ($setting['auto_extension_enabled'] ?? false) !== true => 'enable_auto_extension',
                default => 'auto_extension_recorded',
            };
            $counts[$queue] = ($counts[$queue] ?? 0) + 1;
            if (in_array($queue, ['enable_auto_extension', 'reactivate_existing', 'prepare_title_price_before_reactivation'], true)) {
                $rows[] = ['key' => $row['key'], 'ad_id' => $row['ad_id'], 'agent_id' => $row['agent_id'],
                    'property_id' => $source['property_id'], 'queue' => $queue, 'source_hash' => $source['hash'],
                    'source_url' => $source['url'], 'editor_url' => $row['editor_url'] ?? null,
                    'public_url' => $row['public_url'] ?? null, 'owner_observed_at' => $row['observed_at'],
                    'requires_live_owner_source_and_control_check' => true,
                    'reactivation_guard' => Rumah123TitlePriceSync::REACTIVATION_GUARD,
                    'eligible_for_tayangkan' => $queue === 'reactivate_existing'];
            }
        }
        ksort($counts);

        return ['version' => self::VERSION, 'receipt_guard' => self::RECEIPT_GUARD, 'reactivation_guard' => Rumah123TitlePriceSync::REACTIVATION_GUARD, 'read_only' => true, 'counts' => $counts,
            'pending_count' => count($rows), 'listings' => $details ? $rows : [],
            'rule' => 'Same exact mapped ads only, source still Published. Native automatic extension or selected eligible Tunda → bulk Tayangkan. No drafts, Sold/Cancel, replacements, content audit, paid add-ons or inferred success.'];
    }

    public function generationDecision(array $manifest, ?CarbonImmutable $due = null): array
    {
        $work = $this->worklist($manifest, false);
        $coverage = $manifest['renewal_coverage'] ?? null;
        $at = isset($coverage['observed_at']) ? CarbonImmutable::parse($coverage['observed_at']) : null;
        $fresh = $at && ! $at->isFuture() && $at->gte(now()->subDay()) && (! $due || $at->gte($due));
        // A web register cannot see ads expiring on the external platform. Missing
        // current coverage requires a small dashboard check, not a guessed zero.
        $check = count($manifest['listings']) > 0 && ! $fresh;

        return ['version' => self::VERSION, 'read_only' => true,
            'create_task' => $work['pending_count'] > 0 || $check || ($coverage['expiring_auto_off_count'] ?? 0) > 0,
            'pending_count' => $work['pending_count'], 'dashboard_check_required' => $check,
            'counts' => $work['counts'], 'coverage_observed_at' => $coverage['observed_at'] ?? null];
    }

    public function verifiedResult(array $previous, array $result, ?Property $property, string $observed, string $status, bool $hasTitlePriceResult = false): array
    {
        $register = app(Rumah123Register::class);
        $source = $property ? app(MarketplaceAuditRegister::class)->currentSnapshot($property) : null;
        if (! $property || $property->trashed() || $property->status !== 'Published'
            || ! empty($previous['renewal_hold']) || $status !== 'tayang'
            || ($result['source_hash'] ?? null) !== app(MarketplaceAuditRegister::class)->hash($source)) {
            throw new RuntimeException('Renewal requires exact unchanged Published source and Tayang readback; preserve holds.');
        }
        $at = $register->evidenceTimestamp($result['verified_at'] ?? null);
        if ($at > $observed || $at < ($previous['renewal_result']['verified_at'] ?? '')) {
            throw new RuntimeException('Stale/future renewal readback is not accepted.');
        }
        $action = $result['action'] ?? null;
        if (! in_array($action, ['auto_extension', 'reactivated'], true)
            || ($result['auto_extension_enabled'] ?? null) !== true
            || ! is_string($result['owner_readback'] ?? null) || mb_strlen($result['owner_readback']) < 20
            || mb_strlen($result['owner_readback']) > 4000) {
            throw new RuntimeException('Require actual automatic-extension on readback and a supported action.');
        }
        $register->adEvidenceUrl($result['owner_url'] ?? null, $previous['ad_id']);
        if (! str_starts_with(parse_url($result['owner_url'], PHP_URL_PATH) ?? '', '/customer/')) {
            throw new RuntimeException('Require exact owner-side ad evidence URL.');
        }
        if ($action === 'auto_extension' && $previous['status'] !== 'tayang') {
            throw new RuntimeException('Auto-extension receipt cannot silently reactivate an inactive ad.');
        }
        $clean = array_intersect_key($result, array_flip(['action', 'source_hash', 'auto_extension_enabled', 'owner_url', 'owner_readback']));
        $clean['verified_at'] = $at;
        if ($action === 'reactivated') {
            // Negative observations survive intermediate unknown/active imports.
            // A receipt from an earlier expiry cycle cannot reactivate a later pause.
            $pausedAt = ($previous['status'] ?? null) !== 'tayang' ? ($previous['observed_at'] ?? '') : '';
            foreach ($previous['observations'] ?? [] as $observation) {
                if (($observation['status'] ?? 'unknown') !== 'tayang') {
                    $pausedAt = max($pausedAt, $observation['observed_at'] ?? '');
                }
            }
            if ($at < $pausedAt) {
                throw new RuntimeException('Reactivation readback predates the latest inactive observation; verify this pause cycle again.');
            }
            // A retry of the identical saved result is allowed; new active ads do
            // not become "reactivated" without prior paused/publication evidence.
            $normalized = array_replace($result, ['verified_at' => $at]);
            $sameReceipt = isset($previous['renewal_result'])
                && $register->version($previous['renewal_result']) === $register->version($normalized);
            if ($sameReceipt && $previous['status'] !== 'tayang') {
                throw new RuntimeException('A new inactive cycle requires new reactivation evidence, not the identical old receipt.');
            }
            $retry = $previous['status'] === 'tayang' && $sameReceipt;
            if (! $retry && ($previous['status'] !== 'tunda' || ! $this->previouslyPublished($previous))) {
                throw new RuntimeException('Only an existing previously-published Tunda ad may reactivate. No draft upload.');
            }
            $titlePrice = app(Rumah123TitlePriceSync::class);
            $priceSource = $titlePrice->source($property);
            if (! $retry && (! $titlePrice->reactivationReady($previous, $priceSource)
                || ($titlePrice->reactivationNeedsPreflight($previous, $priceSource) && ! $hasTitlePriceResult)
                || ($previous['reactivation_preflight']['verified_at'] ?? '') > $at)) {
                throw new RuntimeException('Correct and verify paused title/price before Tayangkan; require current preflight and final owner/public title_price_result.');
            }
            $register->adEvidenceUrl($result['public_url'] ?? null, $previous['ad_id']);
            if (str_starts_with(parse_url($result['public_url'], PHP_URL_PATH) ?? '', '/customer/') || ($result['public_visible'] ?? null) !== true) {
                throw new RuntimeException('Reactivation requires independent exact public visibility.');
            }
            $clean['public_url'] = $result['public_url'];
            $clean['public_visible'] = true;
        }

        return $clean;
    }

    /** Complete native paused/expiry check, not a new full-content/active-card audit. */
    public function coverage(array $old, array $input, array $observations): array
    {
        $register = app(Rumah123Register::class);
        $at = $register->evidenceTimestamp($input['observed_at'] ?? null);
        $ids = $input['paused_ad_ids'] ?? null;
        if (! is_array($ids) || count($ids) > 2000 || count(array_unique($ids)) !== count($ids)
            || ($input['paused_count'] ?? null) !== count($ids)
            || ($input['all_paused_pages_checked'] ?? null) !== true || ($input['expiry_filter_checked'] ?? null) !== true
            || ! is_int($input['expiring_auto_off_count'] ?? null) || $input['expiring_auto_off_count'] < 0
            || $at < ($old['renewal_coverage']['observed_at'] ?? '')) {
            throw new RuntimeException('Require fresh complete paused IDs and actual expiry-filter result.');
        }
        $paused = collect($observations)->where('status', 'tunda')->keyBy('ad_id');
        foreach ($ids as $id) {
            if (! is_string($id) || ! preg_match('/^[a-z]{3}\d{5,}$/', $id)
                || ! isset($paused[$id]) || $register->evidenceTimestamp($paused[$id]['observed_at']) > $at
                || CarbonImmutable::parse($paused[$id]['observed_at'])->lt(CarbonImmutable::parse($at)->subDay())) {
                throw new RuntimeException('Every paused ID requires an exact current observation in this same import.');
            }
        }
        $actual = $paused->keys()->sort()->values()->all();
        sort($ids);
        if ($ids !== $actual) {
            throw new RuntimeException('Paused coverage must match all exact Tunda observations.');
        }

        return ['version' => self::VERSION, 'observed_at' => $at, 'paused_ad_ids' => $ids, 'paused_count' => count($ids),
            'all_paused_pages_checked' => true, 'expiry_filter_checked' => true,
            'expiring_auto_off_count' => $input['expiring_auto_off_count'],
            'scope' => 'Native complete Tunda IDs + expiry filter only; not a content audit or full Tayang verification.'];
    }
}
