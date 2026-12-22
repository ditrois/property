<?php

namespace App\Services\RecurringIssues;

use Carbon\CarbonImmutable;
use RuntimeException;
/** Operator-attested existence upper bounds, never guessed publication times. */
class MarketplaceExistenceEvidence
{
    public function validate(array $profile, array $account): array
    {
        $proofs = $profile['existence_evidence'] ?? [];
        if (!is_array($proofs) || !array_is_list($proofs)) {
            throw new RuntimeException('Existence evidence must be an explicit list.');
        }
        $register = app(MarketplaceAuditRegister::class);
        $known = [];
        foreach ([...$profile['unmatched_offer_urls'] ?? [], ...$profile['non_property_offer_urls'] ?? []] as $url) {
            $known[$register->itemId($url)] = true;
        }
        foreach ([...$profile['offers'] ?? [], ...$profile['audit_observations'] ?? [], ...$profile['audit_observation_history'] ?? []] as $row) {
            $known[$register->itemId($row['marketplace_url'] ?? null)] = true;
        }
        foreach ($proofs as $proof) {
            if (!is_array($proof) || ($proof['version'] ?? null) !== 'marketplace-existence-evidence-v1' || ($proof['seller_id'] ?? null) !== ($account['facebookSellerId'] ?? null) || !isset($account['facebookSellerId']) || !isset($known[$register->itemId($proof['marketplace_url'] ?? null)]) || !is_string($proof['basis'] ?? null) || trim($proof['basis']) === '' || !is_array($proof['evidence_urls'] ?? null) || !array_is_list($proof['evidence_urls']) || $proof['evidence_urls'] === []) {
                throw new RuntimeException('Incomplete/conflicting exact-item existence evidence.');
            }
            $read = $this->timestamp($proof['observed_at'] ?? null);
            $bound = $this->timestamp($proof['existed_by'] ?? null);
            if ($bound->gt($read)) {
                throw new RuntimeException('Existence bound cannot be later than the real observation.');
            }
            foreach ($proof['evidence_urls'] as $url) {
                if (!is_string($url) || !preg_match(\App\Support\RuntimePolicy::text('extension.texts.T_19be76238db810371e6c2263'), $url)) {
                    throw new RuntimeException('Existence evidence requires safe operational references.');
                }
            }
        }
        return $proofs;
    }
    private function timestamp(mixed $value): CarbonImmutable
    {
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})T.+(?:Z|[+-]\d{2}:\d{2})$/', $value, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new RuntimeException('Existence evidence needs a real timezone-bearing timestamp.');
        }
        $date = CarbonImmutable::parse($value);
        if ($date->isFuture()) {
            throw new RuntimeException('Future existence evidence is invalid.');
        }
        return $date;
    }
}
