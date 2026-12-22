<?php

namespace App\Services\RecurringIssues;

use Carbon\CarbonImmutable;
use RuntimeException;
/** Reviewed possibility sets; these never certify a mapping or platform status. */
class MarketplacePlanningHolds
{
    public const VERSION = 'marketplace-planning-holds-v1';
    /** @return array<string, array> Exact item ID => reviewed hold. */
    public function validate(array $profile, array $account): array
    {
        $rows = $profile['planning_holds'] ?? [];
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new RuntimeException('Planning holds must be an explicit list.');
        }
        $parser = app(MarketplaceAuditRegister::class);
        $mapped = collect($profile['offers'] ?? [])->keyBy(fn($offer) => $parser->itemId($offer['marketplace_url']));
        $unmatched = array_fill_keys(array_map($parser->itemId(...), $profile['unmatched_offer_urls'] ?? []), true);
        $holds = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new RuntimeException('Invalid planning hold.');
            }
            $id = $parser->itemId($row['marketplace_url'] ?? null);
            $ids = $row['possible_property_ids'] ?? null;
            if (($row['version'] ?? null) !== self::VERSION || isset($holds[$id]) || !isset($mapped[$id]) && !isset($unmatched[$id]) || !isset($account['facebookSellerId']) || ($row['seller_id'] ?? null) !== $account['facebookSellerId'] || isset($profile['seller_id']) && $profile['seller_id'] !== $row['seller_id'] || ($row['scope_complete'] ?? null) !== true || !is_array($ids) || !array_is_list($ids) || $ids === [] || count(array_unique($ids, SORT_REGULAR)) !== count($ids) || count(array_filter($ids, fn($id) => is_int($id) && $id > 0 && $id <= 9007199254740991)) !== count($ids) || isset($mapped[$id]) && !in_array($mapped[$id]['property_id'], $ids, true) || !is_string($row['reason'] ?? null) || trim($row['reason']) === '' || !is_string($row['reviewed_at'] ?? null) || !preg_match('/^\d{4}-\d{2}-\d{2}T.+(?:Z|[+-]\d{2}:\d{2})$/', $row['reviewed_at']) || CarbonImmutable::parse($row['reviewed_at'])->isFuture() || CarbonImmutable::parse($row['reviewed_at'])->format('Y-m-d') !== substr($row['reviewed_at'], 0, 10) || !is_array($row['evidence_urls'] ?? null) || !array_is_list($row['evidence_urls']) || $row['evidence_urls'] === []) {
                throw new RuntimeException('Unbounded, wrong-identity or incomplete planning hold; no capacity released.');
            }
            $unrelated = $row['reviewed_unrelated_properties'] ?? null;
            if (!is_array($unrelated) || !array_is_list($unrelated)) {
                throw new RuntimeException('Explicit source-bound unrelated-property reviews required.');
            }
            $reviewedIds = [];
            foreach ($unrelated as $source) {
                if (!is_array($source) || !is_int($source['property_id'] ?? null) || $source['property_id'] < 1 || $source['property_id'] > 9007199254740991 || isset($reviewedIds[$source['property_id']]) || in_array($source['property_id'], $ids, true) || !is_string($source['source_hash'] ?? null) || !preg_match('/^[a-f0-9]{64}$/', $source['source_hash'])) {
                    throw new RuntimeException('Invalid, duplicate or conflicting unrelated-property source review.');
                }
                $reviewedIds[$source['property_id']] = true;
            }
            foreach ($row['evidence_urls'] as $url) {
                if (!is_string($url) || !preg_match(\App\Support\RuntimePolicy::text('extension.texts.T_19be76238db810371e6c2263'), $url)) {
                    throw new RuntimeException('Planning hold requires operational scope evidence.');
                }
            }
            $holds[$id] = $row;
        }
        return $holds;
    }
}
