<?php

namespace App\Services\RecurringIssues;

use Carbon\CarbonImmutable;
use RuntimeException;

class MarketplaceInventory
{
    public function validate(array $ledger): void
    {
        if (! array_key_exists('marketplace_inventory', $ledger)) {
            return; // Legacy history remains readable; the planner holds new work until reconciliation.
        }
        $profiles = $ledger['marketplace_inventory']['profiles'] ?? null;
        if (! is_array($profiles) || ! array_is_list($profiles)) {
            throw new RuntimeException('Marketplace inventory must contain a profiles list.');
        }
        $accounts = collect(json_decode(file_get_contents(base_path('.github/data/fb-marketplace-accounts.json')), true, flags: JSON_THROW_ON_ERROR)['accounts'])->keyBy('account');
        $seenProfiles = $seenOffers = [];
        foreach ($profiles as $profile) {
            $account = $accounts[$profile['account'] ?? ''] ?? null;
            if (! $account || ($profile['facebook_url'] ?? null) !== $account['facebookUrl']
                || isset($seenProfiles[$profile['account']]) || ! is_bool($profile['complete'] ?? null)
                || ! is_array($profile['offers'] ?? null) || ! array_is_list($profile['offers'])
                || ! is_array($profile['unmatched_offer_urls'] ?? null) || ! array_is_list($profile['unmatched_offer_urls'])) {
                throw new RuntimeException('Invalid or duplicate Marketplace profile inventory.');
            }
            $seenProfiles[$profile['account']] = true;
            $verified = CarbonImmutable::parse($profile['verified_at'] ?? throw new RuntimeException('Missing inventory timestamp.'));
            if ($verified->isFuture()) {
                throw new RuntimeException('Inventory timestamp cannot be in the future.');
            }
            if (isset($profile['non_property_offer_urls']) && (! is_array($profile['non_property_offer_urls']) || ! array_is_list($profile['non_property_offer_urls']))) {
                throw new RuntimeException('Invalid verified non-property URL list.');
            }
            foreach ([...$profile['unmatched_offer_urls'], ...($profile['non_property_offer_urls'] ?? [])] as $url) {
                $id = $this->itemId($url);
                if (isset($seenOffers[$id])) {
                    throw new RuntimeException('Duplicate exact offer across mapping/classification/profile.');
                }
                $seenOffers[$id] = true;
            }
            foreach ($profile['offers'] as $offer) {
                $id = $this->itemId($offer['marketplace_url'] ?? null);
                if (isset($seenOffers[$id]) || ! is_int($offer['property_id'] ?? null) || $offer['property_id'] < 1
                    || ($offer['mapping_verified'] ?? null) !== true
                    || ! in_array($offer['status'] ?? null, ['active', 'under_review', 'rejected', 'unknown', 'sold', 'out_of_stock', 'deleted'], true)
                    || (isset($offer['variant']) && ! in_array($offer['variant'], ['A', 'B', 'C'], true))) {
                    throw new RuntimeException('Invalid, unverified or duplicate Marketplace offer mapping.');
                }
                $seenOffers[$id] = true;
                if (isset($offer['photo_urls']) && (! is_array($offer['photo_urls']) || ! array_is_list($offer['photo_urls']))) {
                    throw new RuntimeException('Invalid source photo list.');
                }
                foreach ($offer['photo_urls'] ?? [] as $url) {
                    if (! is_string($url) || ! str_starts_with($url, 'https://')) {
                        throw new RuntimeException('Invalid source photo URL.');
                    }
                }
            }
            app(MarketplacePlanningHolds::class)->validate($profile, $account);
            app(MarketplaceExistenceEvidence::class)->validate($profile, $account);
        }
    }

    private function itemId(mixed $url): string
    {
        if (! is_string($url) || ! preg_match('~^https://(?:www\.|web\.|m\.)?facebook\.com/marketplace/item/([1-9][0-9]*)/?(?:\?[^#]*)?(?:#.*)?$~', $url, $match)) {
            throw new RuntimeException('An exact Facebook Marketplace item URL is required.');
        }

        return $match[1];
    }
}
