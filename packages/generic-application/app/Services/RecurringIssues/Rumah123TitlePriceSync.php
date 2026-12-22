<?php

namespace App\Services\RecurringIssues;

use App\Models\Property;
use Carbon\CarbonImmutable;
use RuntimeException;

/** Source deltas only. Acceptance is NOT an observation or a full ad audit. */
class Rumah123TitlePriceSync
{
    public const VERSION = 'rumah123-title-price-v2';

    public const REACTIVATION_GUARD = 'rumah123-reactivation-price-guard-v1';

    public const TYPE_GUARD = 'rumah123-transaction-type-deltas-v1';

    public function source(Property $property): array
    {
        $price = $property->publicPriceData();
        $amount = fn ($value) => is_numeric($value) && is_finite((float) $value)
            ? number_format((float) $value, 2, '.', '') : null;

        return ['title' => trim($property->publicText($property->title)),
            'price' => $amount($price['price']), 'price_per' => $price['price_per'],
            'total_price' => $amount($price['total_price']), 'hide_price' => $price['hide_price'], 'type' => $property->type];
    }

    /** Never mutate a saved v2 baseline or recapture today's type on each read. */
    public function comparisonSource(array $row): ?array
    {
        $baseline = $row['title_price_baseline'] ?? null;
        $before = $baseline['source'] ?? null;
        if (! is_array($before) || array_key_exists('type', $before)) {
            return $before;
        }
        $anchor = $row['canonical_now']['legacy_transaction_type_anchor']
            ?? Property::withTrashed()->find($row['mapping']['property_id'] ?? null)?->rumah123_type_anchor;
        if (($anchor['kind'] ?? null) === 'schema_compatibility_only_not_ad_verification'
            && isset($anchor['recorded_at'], $baseline['recorded_at'])
            && CarbonImmutable::parse($baseline['recorded_at'])->lte(CarbonImmutable::parse($anchor['recorded_at']))) {
            $before['type'] = $anchor['type'] ?? null;
        }

        return $before;
    }

    public function usable(?array $source): bool
    {
        return $source && ! ($source['hide_price'] ?? true) && ($source['title'] ?? '') !== ''
            && is_numeric($source['price'] ?? null) && (float) $source['price'] > 0;
    }

    public function worklist(array $manifest, bool $details): array
    {
        $rows = [];
        $counts = [];
        $pending = 0;
        foreach ($manifest['listings'] as $row) {
            $canonical = $row['canonical_now'];
            $source = $canonical['title_price_source'] ?? null;
            $baseline = $row['title_price_baseline'] ?? null;
            $before = $this->comparisonSource($row);
            $typeSetup = is_array($before) && ! array_key_exists('type', $before);
            $changed = [];
            if ($before && $source) {
                foreach (array_keys($source) as $field) {
                    // A missing old schema field is setup, not evidence that an
                    // advertised transaction changed. Paused setup still gates.
                    if ($field === 'type' && ! array_key_exists('type', $before)) {
                        continue;
                    }
                    if (($before[$field] ?? null) !== $source[$field]) {
                        $changed[$field] = ['before' => $before[$field] ?? null, 'after' => $source[$field]];
                    }
                }
            }
            $queue = match (true) {
                ! in_array($row['status'], ['tayang', 'tunda'], true) => 'inactive_preserved',
                ! $canonical => 'identity_hold',
                $canonical['deleted'] || $canonical['status'] !== 'Published' => 'source_not_published_preserved',
                $row['status'] === 'tunda' && ! app(Rumah123Renewal::class)->previouslyPublished($row) => 'inactive_preserved',
                ! $this->usable($source) => 'source_price_hold',
                $row['status'] === 'tunda' && ($changed !== [] || ! $before || $typeSetup) && $this->reactivationReady($row, $source) => 'paused_title_price_prepared',
                $row['status'] === 'tunda' && $changed !== [] => 'paused_title_price_update',
                $row['status'] === 'tunda' && (! $before || $typeSetup) => 'paused_baseline_preflight',
                $row['status'] === 'tunda' => 'inactive_preserved',
                ! $baseline => 'baseline_setup',
                $changed !== [] => 'title_price_update',
                $typeSetup => 'type_baseline_setup',
                default => 'unchanged',
            };
            $counts[$queue] = ($counts[$queue] ?? 0) + 1;
            // Keep unchanged/inactive history in the register, not in the operator's queue.
            if (in_array($queue, ['unchanged', 'inactive_preserved', 'source_not_published_preserved'], true)) {
                continue;
            }
            // A changed but hidden/invalid price is still pending work, not an
            // empty queue merely because it cannot be edited safely yet.
            if ($changed !== []) {
                $pending++;
            }
            $rows[] = ['key' => $row['key'], 'queue' => $queue, 'agent_id' => $row['agent_id'], 'ad_id' => $row['ad_id'],
                'property_id' => $row['mapping']['property_id'] ?? null, 'source_url' => $canonical['url'] ?? null,
                'editor_url' => $row['editor_url'] ?? null, 'public_url' => $row['public_url'] ?? null,
                'before' => $before, 'after' => $source, 'changed_fields' => $changed,
                'source_hash' => $source ? app(Rumah123Register::class)->version($source) : null,
                'baseline_hash' => $baseline ? app(Rumah123Register::class)->version($baseline) : null,
                'baseline_kind' => $baseline['kind'] ?? null, 'exceptions' => $row['exceptions'] ?? [],
                'mapping_verified_at' => $row['mapping']['verified_at'] ?? null, 'owner_observed_at' => $row['observed_at'],
                'requires_live_identity_status_source_and_public_readback' => $queue === 'title_price_update',
                'reactivation_preflight_required' => $row['status'] === 'tunda',
                'reactivation_guard' => self::REACTIVATION_GUARD];
        }
        usort($rows, fn ($a, $b) => [$a['queue'] !== 'title_price_update', $a['property_id'], $a['key']] <=> [$b['queue'] !== 'title_price_update', $b['property_id'], $b['key']]);
        ksort($counts);

        return ['version' => self::VERSION, 'read_only' => true, 'register_version' => $manifest['register_version'],
            'count' => count($manifest['listings']), 'actionable_count' => ($counts['title_price_update'] ?? 0) + ($counts['paused_title_price_update'] ?? 0),
            'pending_update_count' => $pending, 'transaction_type_guard' => self::TYPE_GUARD,
            'price_readback_guard' => Rumah123PriceReadback::VERSION,
            'counts' => $counts, 'listings' => $details ? $rows : [],
            'rule' => 'Website title/price deltas on mapped active or previously-published paused Published ads. Paused corrections/preflight precede reactivation; final public readback alone advances the baseline. Historical acceptance is not full fact verification. No full inventory/media audit or automatic external writes. Preserve all holds/skips/exceptions.'];
    }

    /** A paused correction is not a public result and never advances the baseline. */
    public function reactivationNeedsPreflight(array $row, array $source): bool
    {
        $before = $this->comparisonSource($row);
        $register = app(Rumah123Register::class);

        // MySQL JSON reorders object keys; that is not a title/price difference.
        return ! is_array($before) || $register->version($before) !== $register->version($source);
    }

    public function reactivationReady(array $row, array $source): bool
    {
        if (! $this->usable($source)) {
            return false;
        }
        if (! $this->reactivationNeedsPreflight($row, $source)) {
            return true;
        }
        $register = app(Rumah123Register::class);
        $proof = $row['reactivation_preflight'] ?? [];

        return ($proof['source_hash'] ?? null) === $register->version($source)
            && array_key_exists('baseline_hash', $proof)
            && $proof['baseline_hash'] === (isset($row['title_price_baseline']) ? $register->version($row['title_price_baseline']) : null)
            && ($proof['title_price_aligned'] ?? false) === true;
    }

    public function verifiedPausedPreflight(array $previous, array $result, ?Property $property, string $observed): array
    {
        $register = app(Rumah123Register::class);
        $source = $property ? $this->source($property) : null;
        if (! $property || $property->trashed() || $property->status !== 'Published' || ! $this->usable($source)
            || ($previous['status'] ?? null) !== 'tunda' || ! isset($previous['mapping'])
            || ! app(Rumah123Renewal::class)->previouslyPublished($previous) || ! empty($previous['renewal_hold'])
            || ($result['source_hash'] ?? null) !== $register->version($source)
            || ! array_key_exists('baseline_hash', $result)
            || $result['baseline_hash'] !== (isset($previous['title_price_baseline']) ? $register->version($previous['title_price_baseline']) : null)
            || ($result['title_price_aligned'] ?? null) !== true) {
            throw new RuntimeException('Paused title/price preflight requires exact current Published source, baseline, prior publication and saved owner alignment.');
        }
        $at = $register->evidenceTimestamp($result['verified_at'] ?? null);
        if ($at > $observed || CarbonImmutable::parse($at)->lt($property->rumah123_title_price_changed_at ?? $property->updated_at)
            || $at < ($previous['reactivation_preflight']['verified_at'] ?? '')) {
            throw new RuntimeException('Paused owner readback predates the current source or is stale/future.');
        }
        $owner = $result['owner'] ?? [];
        $register->adEvidenceUrl($owner['url'] ?? null, $previous['ad_id']);
        if (! str_starts_with(parse_url($owner['url'], PHP_URL_PATH) ?? '', '/customer/')) {
            throw new RuntimeException('Paused correction needs the exact owner editor URL.');
        }
        foreach (['title', 'price_text'] as $field) {
            if (! is_string($owner[$field] ?? null) || trim($owner[$field]) === '' || mb_strlen($owner[$field]) > 2000) {
                throw new RuntimeException('Record actual saved paused-ad title and price readbacks.');
            }
        }
        app(Rumah123PriceReadback::class)->verify($owner['price_text'], $property);

        return ['version' => self::REACTIVATION_GUARD, 'source_hash' => $register->version($source),
            'baseline_hash' => $result['baseline_hash'], 'verified_at' => $at, 'title_price_aligned' => true,
            'owner' => array_intersect_key($owner, array_flip(['url', 'title', 'price_text']))];
    }

    public function generationDecision(?array $manifest = null, ?CarbonImmutable $due = null): array
    {
        $manifest ??= app(Rumah123Register::class)->manifest();
        $work = $this->worklist($manifest, false);
        $renewal = app(Rumah123Renewal::class)->generationDecision($manifest, $due);

        return ['version' => 'rumah123-maintenance-conditional-v2', 'read_only' => true,
            'create_task' => $work['pending_update_count'] > 0 || $renewal['create_task'],
            'pending_update_count' => $work['pending_update_count'],
            'renewal' => $renewal,
            'register_version' => $manifest['register_version'], 'counts' => $work['counts'],
            'reason' => $work['pending_update_count'] > 0
                ? 'Website title/price changes need reconciliation.'
                : ($renewal['create_task'] ? 'Check native expiry/paused queue or reconcile eligible same-ad renewal; preserve excluded history.'
                    : 'No detected website title/price changes or eligible renewal work after fresh coverage; no issue or occurrence comment. Preserved holds remain visible in Admin.')];
    }

    /** Explicit Admin action, one-time per exact ad; never refresh an existing baseline. */
    public function acceptHistory(array $payload, array $manifest): array
    {
        if (isset($payload['title_price_policy'])) {
            return $payload;
        }
        $accepted = [];
        foreach ($manifest['listings'] as $row) {
            $source = $row['canonical_now'];
            if (isset($row['title_price_baseline']) || $row['status'] !== 'tayang' || ! $source
                || $source['deleted'] || $source['status'] !== 'Published' || ! $this->usable($source['title_price_source'])) {
                continue;
            }
            $baseline = ['kind' => 'owner_accepted_history', 'recorded_at' => now()->utc()->toIso8601String(),
                'source' => $source['title_price_source'],
                'basis' => 'Owner 16 November 2026: accept historical ads as-is; future maintenance only for website title/price changes. Not an ad verification or approval.'];
            $payload['listings'][$row['key']]['title_price_baseline'] = $baseline;
            $payload['listings'][$row['key']]['title_price_history'][] = $baseline;
            $accepted[] = $row['key'];
        }
        if ($accepted !== []) {
            $payload['title_price_policy'] = ['version' => self::VERSION, 'accepted_at' => now()->utc()->toIso8601String(),
                'accepted_keys' => $accepted, 'scope' => 'One-time owner acceptance; future/new ads require actual title/price readback.'];
        }

        return $payload;
    }

    /** Called only by the guarded evidence importer, after exact owner/public readback. */
    public function verifiedResult(array $previous, array $result, ?Property $property, string $observed, bool $verifiedReactivation = false): array
    {
        $register = app(Rumah123Register::class);
        $source = $property ? $this->source($property) : null;
        if (! $property || $property->trashed() || $property->status !== 'Published' || ! $this->usable($source)
            || ($result['source_hash'] ?? null) !== $register->version($source)) {
            throw new RuntimeException('Title/price source or baseline changed. Reload; no acknowledgement saved.');
        }
        if (! isset($previous['mapping']) || ($previous['status'] !== 'tayang' && ! ($verifiedReactivation && $previous['status'] === 'tunda'))) {
            throw new RuntimeException('Verified title/price result requires an existing mapped active ad.');
        }
        $at = $register->evidenceTimestamp($result['verified_at'] ?? null);
        if ($at > $observed || CarbonImmutable::parse($at)->lt($property->rumah123_title_price_changed_at ?? $property->updated_at)
            || $at < ($previous['title_price_baseline']['recorded_at'] ?? '')
            || ($verifiedReactivation && $at < ($previous['reactivation_preflight']['verified_at'] ?? ''))) {
            throw new RuntimeException('Title/price readback must follow the current source change and baseline, and not exceed owner observation.');
        }
        $readbacks = [];
        foreach (['owner', 'public'] as $side) {
            $read = $result[$side] ?? [];
            $url = $read['url'] ?? '';
            $register->adEvidenceUrl($url, $previous['ad_id']);
            $isOwner = str_starts_with(parse_url($url, PHP_URL_PATH) ?? '', '/customer/');
            if (($side === 'owner') !== $isOwner) {
                throw new RuntimeException('Require distinct owner editor and buyer-facing public ad URLs.');
            }
            foreach (['title', 'price_text'] as $field) {
                if (! is_string($read[$field] ?? null) || trim($read[$field]) === '' || mb_strlen($read[$field]) > 2000) {
                    throw new RuntimeException('Require actual owner and public title/price readbacks.');
                }
            }
            $readbacks[$side] = array_intersect_key($read, array_flip(['url', 'title', 'price_text']));
            $prices[$side] = app(Rumah123PriceReadback::class)->verify($read['price_text'], $property);
        }
        if ($prices['owner']['period'] !== $prices['public']['period']) {
            throw new RuntimeException('Owner and public rental periods disagree; baseline was not advanced.');
        }

        $baseline = ['kind' => 'verified_title_price', 'recorded_at' => $at, 'source' => $source, 'readbacks' => $readbacks];
        // An exact retry of a saved receipt is a no-op, not a second advancement.
        if (isset($previous['title_price_baseline']) && $register->version($baseline) === $register->version($previous['title_price_baseline'])) {
            return $previous['title_price_baseline'];
        }
        if (($result['baseline_hash'] ?? null) !== (isset($previous['title_price_baseline']) ? $register->version($previous['title_price_baseline']) : null)) {
            throw new RuntimeException('Title/price baseline changed. Reload; no acknowledgement saved.');
        }

        return $baseline;
    }
}
