<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Explicit one-time source comparison points, never Facebook verification or approval. */
class FbMarketplaceHistoricalBaselines
{
    public const KEY = 'fb-marketplace-history-baselines-v1';

    private const COLUMNS = ['id', 'property_id', 'seller_id', 'item_id', 'status', 'protected', 'legacy',
        'baseline_verified', 'version', 'accepted_title_price_baseline'];

    private const SOURCE_COLUMNS = ['id', 'title', 'status', 'harga_jual', 'harga_per', 'type', 'hide_price', 'deleted_at'];

    public function hash(array $data): string
    {
        $canonical = function ($value) use (&$canonical) {
            if (! is_array($value)) {
                return $value;
            }
            if (! array_is_list($value)) {
                ksort($value);
            }

            return array_map($canonical, $value);
        };

        return hash('sha256', json_encode($canonical($data), JSON_THROW_ON_ERROR));
    }

    public function acceptedSource(FbMarketplaceListing $listing): ?array
    {
        $accepted = $listing->accepted_title_price_baseline;
        if (! $listing->legacy || ! is_array($accepted) || ($accepted['version'] ?? null) !== self::KEY
            || ($accepted['kind'] ?? null) !== 'owner_accepted_history'
            || ($accepted['listing_id'] ?? null) !== $listing->id || ($accepted['property_id'] ?? null) !== $listing->property_id
            || ($accepted['seller_id'] ?? null) !== $listing->seller_id || ($accepted['item_id'] ?? null) !== $listing->item_id
            || ! is_array($accepted['source'] ?? null) || ($accepted['source']['property_id'] ?? null) !== $listing->property_id
            || ($accepted['source_hash'] ?? null) !== $this->hash($accepted['source'])) {
            return null;
        }

        return $accepted['source'];
    }

    public function receipt(): ?array
    {
        return RecurringIssueState::where('key', self::KEY)->first()?->payload;
    }

    public function preview(): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);

        return $this->plan($this->listings());
    }

    private function listings(bool $locked = false): Collection
    {
        // Lock source first, then offers, matching the existing observation writer's order.
        $properties = Property::withTrashed()->select(self::SOURCE_COLUMNS)->orderBy('id');
        $listings = FbMarketplaceListing::select(self::COLUMNS)->orderBy('id');
        if ($locked) {
            $properties->lockForUpdate();
            $listings->lockForUpdate();
        }
        $sources = $properties->get()->keyBy('id');

        return $listings->get()->each(fn ($listing) => $listing->setRelation('property', $sources->get($listing->property_id)));
    }

    private function plan(Collection $listings): array
    {
        $workflow = app(FbMarketplaceWorkflow::class);
        $profiles = $workflow->profiles();
        $candidates = $counts = $excluded = [];
        foreach ($listings as $listing) {
            $p = $listing->property;
            $source = $p ? $workflow->snapshot($p) : null;
            $reason = match (true) {
                $listing->protected => 'protected_skip_hold_or_exception',
                ! isset($profiles[$listing->seller_id]) => 'unmapped_or_retired_profile',
                ! $listing->legacy => 'nonlegacy_requires_actual_readback',
                $listing->baseline_verified => 'existing_verified_baseline',
                $listing->accepted_title_price_baseline !== null => 'existing_acceptance_preserved',
                ! in_array($listing->status, ['active', 'under_review', 'unknown'], true) => 'inactive_preserved',
                ! $p || $p->trashed() || $p->status !== 'Published' => 'source_not_published',
                trim($source['title']) === '' || (! $source['hide_price'] && (! is_numeric($source['price']) || ! is_finite((float) $source['price']) || (float) $source['price'] <= 0)) => 'source_title_price_hold',
                default => null,
            };
            if ($reason !== null) {
                $excluded[$reason] = ($excluded[$reason] ?? 0) + 1;

                continue;
            }
            $candidates[] = ['listing_id' => $listing->id, 'version' => $listing->version, 'seller_id' => $listing->seller_id,
                'item_id' => $listing->item_id, 'property_id' => $listing->property_id, 'status' => $listing->status,
                'source' => $source, 'source_hash' => $this->hash($source)];
            $counts[$listing->seller_id] = ($counts[$listing->seller_id] ?? 0) + 1;
        }
        $receipt = $this->receipt();

        return ['version' => self::KEY, 'already_accepted' => $receipt !== null,
            'candidate_count' => count($candidates), 'by_seller' => $counts, 'excluded' => $excluded,
            'fingerprint' => $this->hash($candidates), 'candidates' => $candidates,
            'receipt' => $receipt ? array_diff_key($receipt, ['listing_ids' => true]) : null,
            'external_writes' => 0, 'approval_changes' => 0];
    }

    public function accept(string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);

        return Cache::lock(self::KEY, 600)->block(5, fn () => DB::transaction(function () use ($fingerprint) {
            if ($receipt = $this->receipt()) {
                return $receipt; // A retry must never reset later source deltas or accept new offers.
            }
            $plan = $this->plan($this->listings(locked: true));
            if ($plan['candidate_count'] === 0 || ! hash_equals($plan['fingerprint'], $fingerprint)) {
                throw ValidationException::withMessages(['historicalBaseline' => 'Preview berubah/kosong. Muat ulang preview; tidak ada baseline atau bukti ditimpa.']);
            }
            $at = now()->utc()->toIso8601String();
            $beforeHash = hash_init('sha256');
            $afterHash = hash_init('sha256');
            foreach ($plan['candidates'] as $candidate) {
                // Bounded full-row history: do not hydrate 665 legacy payloads simultaneously.
                $listing = FbMarketplaceListing::findOrFail($candidate['listing_id']);
                $before = $listing->toArray();
                $preserved = fn ($row) => array_diff_key($row, array_flip(['accepted_title_price_baseline', 'version', 'updated_at']));
                hash_update($beforeHash, $this->hash($preserved($before)));
                $listing->accepted_title_price_baseline = ['version' => self::KEY, 'kind' => 'owner_accepted_history',
                    'listing_id' => $listing->id, 'seller_id' => $listing->seller_id, 'item_id' => $listing->item_id,
                    'property_id' => $listing->property_id, 'source' => $candidate['source'], 'source_hash' => $candidate['source_hash'],
                    'accepted_at' => $at, 'actor_id' => auth()->id(),
                    'basis' => 'Owner explicitly requested historical Facebook title/price starting points on 17 November 2026. Not current platform alignment, approval or full content verification.'];
                $listing->version++;
                $listing->save();
                $saved = $listing->fresh();
                $after = $saved->toArray();
                hash_update($afterHash, $this->hash($preserved($after)));
                // MySQL may reorder object keys; compare canonical hashes, not PHP array order.
                if ($this->hash($this->acceptedSource($saved) ?? []) !== $candidate['source_hash']) {
                    throw ValidationException::withMessages(['historicalBaseline' => 'Readback baseline tidak cocok; seluruh batch dibatalkan.']);
                }
                DB::table('fb_marketplace_listing_events')->insert(['listing_id' => $listing->id, 'actor_id' => auth()->id(),
                    'kind' => 'historical_title_price_accepted', 'before' => json_encode($before, JSON_THROW_ON_ERROR),
                    'after' => json_encode($after, JSON_THROW_ON_ERROR), 'created_at' => now()]);
            }
            $beforeHash = hash_final($beforeHash);
            $afterHash = hash_final($afterHash);
            if (! hash_equals($beforeHash, $afterHash)) {
                throw ValidationException::withMessages(['historicalBaseline' => 'Field non-target berubah; seluruh batch dibatalkan.']);
            }
            $receipt = ['version' => self::KEY, 'accepted_at' => $at, 'actor_id' => auth()->id(),
                'count' => $plan['candidate_count'], 'by_seller' => $plan['by_seller'], 'excluded' => $plan['excluded'],
                'listing_ids' => array_column($plan['candidates'], 'listing_id'), 'plan_fingerprint' => $fingerprint,
                'preserved_fields_before_sha256' => $beforeHash, 'preserved_fields_after_sha256' => $afterHash,
                'approval_changes' => 0, 'external_writes' => 0];
            RecurringIssueState::create(['key' => self::KEY, 'payload' => $receipt]);
            if ($this->hash($this->receipt() ?? []) !== $this->hash($receipt)) {
                throw ValidationException::withMessages(['historicalBaseline' => 'Readback receipt gagal; tidak ada perubahan parsial.']);
            }

            return $receipt;
        }));
    }
}
