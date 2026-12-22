<?php

namespace App\Services\RecurringIssues;

use App\Models\Property;
use Carbon\CarbonImmutable;
use RuntimeException;
/** Operator-attested owner observations, not automatic Facebook discovery. */
class MarketplaceAuditRegister
{
    public const VERSION = 'listing-execution-v1';
    public function merge(array $ledger, array $document): array
    {
        if (($document['version'] ?? null) !== 1 || !is_array($document['profiles'] ?? null) || !array_is_list($document['profiles']) || $document['profiles'] === []) {
            throw new RuntimeException('An explicit version 1 profiles audit is required.');
        }
        $accounts = collect(json_decode(file_get_contents(base_path('.github/data/fb-marketplace-accounts.json')), true, flags: JSON_THROW_ON_ERROR)['accounts'])->filter(fn($a) => ($a['dailyMarketplaceEnabled'] ?? true) !== false)->keyBy('account');
        $profiles = collect($ledger['marketplace_inventory']['profiles'] ?? [])->keyBy('account')->all();
        $seen = [];
        $allObservedIds = [];
        foreach ($document['profiles'] as $profile) {
            $account = $accounts[$profile['account'] ?? ''] ?? null;
            if (!$account || isset($seen[$profile['account']]) || ($profile['facebook_url'] ?? null) !== $account['facebookUrl'] || !is_bool($profile['complete'] ?? null) || !is_array($profile['observations'] ?? null) || !array_is_list($profile['observations']) || ($profile['seller_id'] ?? null) !== ($account['facebookSellerId'] ?? null)) {
                throw new RuntimeException('Invalid, retired or duplicate audit profile.');
            }
            $seen[$profile['account']] = true;
            $this->evidence($profile['coverage_evidence_urls'] ?? null);
            $verified = $this->timestamp($profile['verified_at'] ?? null);
            $old = $profiles[$profile['account']] ?? [];
            if (isset($old['verified_at']) && $verified->lt(CarbonImmutable::parse($old['verified_at']))) {
                throw new RuntimeException('A newer profile audit already exists; refresh before importing.');
            }
            $offers = [];
            $unmatched = collect($old['unmatched_offer_urls'] ?? [])->mapWithKeys(fn($url) => [$this->itemId($url) => $url])->all();
            $products = collect($old['non_property_offer_urls'] ?? [])->mapWithKeys(fn($url) => [$this->itemId($url) => $url])->all();
            $observations = [];
            $ids = [];
            $oldOffers = collect($old['offers'] ?? [])->keyBy(fn($o) => $this->itemId($o['marketplace_url']));
            $oldObservations = collect($old['audit_observations'] ?? [])->keyBy(fn($o) => $this->itemId($o['marketplace_url']));
            foreach ($profile['observations'] as $row) {
                $id = $this->itemId($row['marketplace_url'] ?? null);
                if (isset($ids[$id]) || isset($allObservedIds[$id]) || ($row['seller_id'] ?? null) !== $profile['seller_id'] || !in_array($row['classification'] ?? null, ['mapped_property', 'unmatched_property', 'non_property', 'excluded'], true) || !in_array($row['status'] ?? null, [...self::statuses(), 'removed'], true) || !is_string($row['original_title'] ?? null) || $row['original_title'] === '' || !is_string($row['title'] ?? null) || $row['title'] === '' || !is_string($row['basis'] ?? null) || trim($row['basis']) === '') {
                    throw new RuntimeException('Invalid/duplicate owner observation; no import performed.');
                }
                $ids[$id] = true;
                $allObservedIds[$id] = true;
                if ($row['classification'] === 'excluded' && $row['status'] === 'active') {
                    throw new RuntimeException('An active offer cannot be excluded from classification/matching.');
                }
                $checked = $this->timestamp($row['verified_at'] ?? null);
                // The profile freshness cannot be newer than its oldest owner read.
                if ($verified->gt($checked)) {
                    throw new RuntimeException('Profile timestamp overstates an individual owner verification.');
                }
                $evidence = $this->evidence($row['evidence_urls'] ?? null);
                $clean = array_intersect_key($row, array_flip(['marketplace_url', 'seller_id', 'classification', 'status', 'original_title', 'title', 'basis', 'verified_at', 'evidence_urls', 'title_outcome']));
                foreach (['permanent_skip', 'accepted_exception'] as $flag) {
                    if (array_key_exists($flag, $row) || isset($oldObservations[$id][$flag])) {
                        $clean[$flag] = ($oldObservations[$id][$flag] ?? false) || ($row[$flag] ?? false);
                    }
                }
                if ($row['classification'] === 'mapped_property') {
                    if (!is_int($row['property_id'] ?? null) || $row['property_id'] < 1 || !preg_match('/^[A-Z0-9]{3}$/', $row['code'] ?? '') || !is_array($row['source_snapshot'] ?? null)) {
                        throw new RuntimeException('A verified property identity, allocated code and source snapshot are required.');
                    }
                    $previous = $oldOffers->get($id, []);
                    if ($previous && $previous['property_id'] !== $row['property_id']) {
                        throw new RuntimeException('Existing exact-item mapping conflicts; reconcile explicitly, do not overwrite it.');
                    }
                    $snapshot = $this->snapshot($row['source_snapshot']);
                    if ($snapshot['id'] !== $row['property_id'] || $snapshot['code'] !== $row['code']) {
                        throw new RuntimeException('Source snapshot identity/code conflict.');
                    }
                    $clean += ['property_id' => $row['property_id'], 'code' => $row['code'], 'source_snapshot' => $snapshot];
                    $offers[] = array_replace($previous, ['property_id' => $row['property_id'], 'marketplace_url' => $row['marketplace_url'], 'mapping_verified' => true, 'status' => $row['status'], 'title' => $row['title'], 'original_title' => $row['original_title'], 'mapping_basis' => $row['basis'], 'verified_at' => $row['verified_at'], 'evidence_urls' => $evidence, 'source_snapshot' => $snapshot, 'source_hash' => $this->hash($snapshot)]);
                    unset($unmatched[$id], $products[$id]);
                    // Never invent A/B/C or claim a canonical gallery photo was the observed cover.
                } elseif ($row['classification'] === 'non_property') {
                    $products[$id] = $row['marketplace_url'];
                    unset($unmatched[$id]);
                } elseif ($row['classification'] === 'unmatched_property') {
                    $unmatched[$id] = $row['marketplace_url'];
                }
                $observations[] = $clean;
            }
            if (($profile['candidate_count'] ?? null) !== count($observations) || ($profile['active_count'] ?? null) !== count(array_filter($observations, fn($r) => $r['status'] === 'active'))) {
                throw new RuntimeException('Declared counts do not match exact owner observations.');
            }
            $holdProfile = array_replace($old, ['offers' => collect([...$oldOffers->values()->all(), ...$offers])->keyBy(fn($offer) => $this->itemId($offer['marketplace_url']))->values()->all(), 'unmatched_offer_urls' => array_values($unmatched), 'planning_holds' => $profile['planning_holds'] ?? $old['planning_holds'] ?? []]);
            $holds = app(MarketplacePlanningHolds::class)->validate($holdProfile, $account);
            // Preserve historical offers absent from this audit. Absence is not
            // inactive evidence. An explicitly bounded hold excludes every
            // possible related property rather than demanding a never-retry read.
            $missing = [];
            foreach ($oldOffers as $id => $offer) {
                if (!isset($ids[$id])) {
                    $offers[] = $offer;
                    if (in_array($offer['status'], ['active', 'under_review', 'rejected', 'unknown'], true) && !isset($holds[$id])) {
                        $missing[] = $offer['marketplace_url'];
                    }
                } elseif (!collect($offers)->contains(fn($o) => $this->itemId($o['marketplace_url']) === (string) $id)) {
                    throw new RuntimeException('A previously mapped offer became unmatched/excluded; explicit reconciliation is required.');
                }
            }
            $profiles[$profile['account']] = array_replace($old, ['account' => $profile['account'], 'facebook_url' => $profile['facebook_url'], 'seller_id' => $profile['seller_id'], 'complete' => $profile['complete'] && $missing === [], 'verified_at' => $verified->toIso8601String(), 'offers' => $offers, 'unmatched_offer_urls' => array_values($unmatched), 'non_property_offer_urls' => array_values($products), 'audit_observations' => $observations, 'candidate_count' => count($observations), 'active_count' => $profile['active_count'], 'audit_observation_history' => array_values(array_unique([...$old['audit_observation_history'] ?? [], ...$old['audit_observations'] ?? []], SORT_REGULAR)), 'planning_holds' => array_values($holds), 'existence_evidence' => array_values(array_unique([...$old['existence_evidence'] ?? [], ...$profile['existence_evidence'] ?? []], SORT_REGULAR)), 'coverage_evidence_urls' => $profile['coverage_evidence_urls'], 'missing_historical_offer_urls' => $missing]);
        }
        $ledger['marketplace_inventory'] = array_replace($ledger['marketplace_inventory'] ?? [], ['version' => self::VERSION, 'profiles' => array_values($profiles)]);
        app(MarketplaceInventory::class)->validate($ledger);
        return $ledger;
    }
    public static function statuses(): array
    {
        return ['active', 'under_review', 'rejected', 'unknown', 'sold', 'out_of_stock', 'deleted'];
    }
    private function evidence(mixed $urls): array
    {
        if (!is_array($urls) || !array_is_list($urls) || $urls === []) {
            throw new RuntimeException('Operational evidence for owner coverage and each observation is required.');
        }
        foreach ($urls as $url) {
            if (!is_string($url) || !preg_match(\App\Support\RuntimePolicy::text('extension.texts.T_19be76238db810371e6c2263'), $url)) {
                throw new RuntimeException('Evidence must reference Ditrois issues or the operational sheet, never secrets or signed media.');
            }
        }
        return $urls;
    }
    public function itemId(mixed $url): string
    {
        if (!is_string($url) || !preg_match('~^https://(?:www\.|web\.|m\.)?facebook\.com/marketplace/item/([1-9][0-9]*)/?(?:\?[^#]*)?(?:#.*)?$~', $url, $m)) {
            throw new RuntimeException('Exact Marketplace item URL required, not a promotion target.');
        }
        return $m[1];
    }
    private function timestamp(mixed $value): CarbonImmutable
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T.+(?:Z|[+-]\d{2}:\d{2})$/', $value)) {
            throw new RuntimeException('Explicit timezone-bearing verification time required.');
        }
        $date = CarbonImmutable::parse($value);
        if ($date->isFuture()) {
            throw new RuntimeException('Future verification timestamp.');
        }
        return $date;
    }
    public function snapshot(array $api): array
    {
        $number = function ($v) {
            if ($v === null || $v === '') {
                return null;
            }
            if (!is_numeric($v) || !is_finite((float) $v)) {
                throw new RuntimeException('Source measurements/prices must be finite numbers, not guessed zeroes.');
            }
            return number_format((float) $v, 2, '.', '');
        };
        $photo = function ($v) {
            $path = rawurldecode(parse_url((string) $v, PHP_URL_PATH) ?: (string) $v);
            $at = strpos($path, 'property/');
            return $at === false ? $path : substr($path, $at);
        };
        return ['id' => (int) ($api['id'] ?? 0), 'code' => $api['marketplace_code'] ?? $api['code'] ?? null, 'title' => $api['title'] ?? null, 'type' => $api['type'] ?? null, 'location_id' => (int) ($api['location_id'] ?? 0), 'price' => $number($api['price'] ?? null), 'price_per' => $api['price_per'] ?? null, 'specs' => array_map($number, array_replace(array_fill_keys(['bedrooms', 'bathrooms', 'floors', 'land_area_m2', 'building_area_m2'], null), array_intersect_key($api['specs'] ?? [], array_flip(['bedrooms', 'bathrooms', 'floors', 'land_area_m2', 'building_area_m2'])))), 'primary_image' => $photo($api['primary_image'] ?? ''), 'marketplace_images' => array_map($photo, $api['marketplace_images'] ?? [])];
    }
    public function currentSnapshot(Property $p): array
    {
        return $this->snapshot(['id' => $p->id, 'marketplace_code' => $p->marketplaceCode?->code, 'title' => $p->title, 'type' => $p->type, 'location_id' => $p->location_id, 'price' => $p->harga_jual, 'price_per' => $p->harga_per, 'specs' => ['bedrooms' => $p->jumlah_kamar, 'bathrooms' => $p->jumlah_kamar_mandi, 'floors' => $p->jumlah_lantai, 'land_area_m2' => $p->luas_tanah, 'building_area_m2' => $p->luas_bangunan], 'primary_image' => $p->coverImagePath(), 'marketplace_images' => $p->photos ?? []]);
    }
    public function hash(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
