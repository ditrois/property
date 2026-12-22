<?php

declare(strict_types=1);

namespace App\PrivateRuntime\Catalogue;

use App\Contracts\CatalogueModelWrites;
use App\Jobs\GenerateRumah123Export;
use App\Jobs\MatchPublishedPropertyToBuyers;
use App\Jobs\ReconcileAuctionSocialQueue;
use App\Models\Auction;
use App\Models\BufferAccount;
use App\Models\MarketplacePropertyCode;
use App\Models\Property;
use App\Models\PropertySlugHistory;
use App\Services\FbMarketplaceWorkflow;
use App\Services\Lelang\AuctionSocialApproval;
use App\Services\Lelang\LotDetailChecklist;
use App\Services\ReadyVideos\VideoCampaigns;
use App\Services\Rumahpost\RumahpostSyncDispatcher;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class OperationalModelWrites implements CatalogueModelWrites
{
    public function registerPropertyHooks(): void
    {
        Property::created(fn (Property $property) => MarketplacePropertyCode::allocate($property->id));
        // Property-triggered outbox, not a daily random-posting generator.
        Property::created(fn (Property $property) => app(FbMarketplaceWorkflow::class)->propertyCreated($property));
        Property::updated(fn (Property $property) => $property->wasChanged('status')
            ? app(FbMarketplaceWorkflow::class)->published($property) : null);
        Property::updated(fn (Property $property) => app(VideoCampaigns::class)->propertyChanged($property));
        Property::deleted(fn (Property $property) => app(VideoCampaigns::class)->propertyChanged($property));
        Property::saving(function (Property $property): void {
            if ($property->isDirty(['title', 'harga_jual', 'harga_per', 'hide_price', 'type'])) {
                $property->fb_title_price_changed_at = now();
            }
            // Relevant source clock, not an ad observation. Photo/notes/marker
            // edits must not invalidate a genuine title/price readback.
            if ($property->isDirty(['title', 'harga_jual', 'harga_per', 'luas_tanah', 'hide_price', 'type'])) {
                $property->rumah123_title_price_changed_at = now();
            }
            if (empty($property->slug) && (! $property->exists || array_key_exists('slug', $property->getAttributes()))) {
                $property->slug = Property::generateUniqueSlug($property->title, $property->getKey());
            }

            if ($property->isDirty('slug')) {
                if (strlen($property->slug) > 191 || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $property->slug)
                    || Property::slugIsTaken($property->slug, $property->getKey())) {
                    throw ValidationException::withMessages(['slug' => 'URL properti sudah dipakai atau tidak valid.']);
                }
                if ($property->exists && $property->getRawOriginal('slug')) {
                    $alias = PropertySlugHistory::firstOrCreate([
                        'slug' => $property->getRawOriginal('slug'),
                    ], ['property_id' => $property->id]);
                    if ((int) $alias->property_id !== (int) $property->id) {
                        throw ValidationException::withMessages(['slug' => 'URL lama sudah dicadangkan untuk properti lain.']);
                    }
                }
            }

            if ($property->status === 'Published' && empty($property->verified_at)) {
                $property->verified_at = now();
            }
        });

        $invalidate = function (Property $property): void {
            Cache::forget('home:v2');
            Cache::forget('home:v3');
            Cache::forget('home:v4');
            Cache::forget('properties:sidebar:v2');
            Cache::forget('property:show:'.$property->id);
            Cache::forget('property:show:v2:'.$property->id);
            if (! empty($property->slug)) {
                Cache::forget('property:show:'.$property->slug);
                Cache::forget('property:show:v2:'.$property->slug);
            }
            if ($property->wasChanged('slug') && $property->getRawOriginal('slug')) {
                Cache::forget('property:show:'.$property->getRawOriginal('slug'));
                Cache::forget('property:show:v2:'.$property->getRawOriginal('slug'));
            }
            Cache::forget('sitemap:v1');
            // A similar-property card may be cached on any other detail page.
            // Version the shared public payload when visibility changes.
            if ($property->wasChanged('hide_price')) {
                Cache::forever('properties:price-visibility-version', (string) Str::uuid());
            }
        };

        Property::saved($invalidate);
        Property::deleted($invalidate);

        // Auto-dispatch Rumah123 export when a property is published.
        // Two paths so we never fire on no-op saves:
        //   - created with status=Published             → created hook
        //   - existing row updated and status changes   → updated hook + getChanges()
        // posted_on_rumah123_at guard prevents re-export of properties already
        // marked live on rumah123.
        $dispatchExport = function (Property $property): void {
            if ($property->status === 'Published' && $property->posted_on_rumah123_at === null) {
                GenerateRumah123Export::dispatch(propertyId: $property->id);
            }
        };

        $dispatchBuyerMatching = function (Property $property): void {
            if ($property->status === 'Published' && $property->buyer_matching_analyzed_at === null) {
                MatchPublishedPropertyToBuyers::dispatch(propertyId: $property->id);
            }
        };

        Property::created($dispatchExport);
        Property::created($dispatchBuyerMatching);

        Property::updated(function (Property $property) use ($dispatchBuyerMatching, $dispatchExport): void {
            if (array_key_exists('status', $property->getChanges())) {
                $dispatchExport($property);
                $dispatchBuyerMatching($property);
            }
        });

        // Push listing changes to each connected RumahPost account. The
        // dispatcher decides whether a changed column is one the payload
        // carries, and no-ops entirely while the integration is unconfigured.
        Property::created(fn (Property $property) => RumahpostSyncDispatcher::propertyCreated($property));
        Property::updated(fn (Property $property) => RumahpostSyncDispatcher::propertyUpdated($property));
        Property::deleted(fn (Property $property) => RumahpostSyncDispatcher::propertyDeleted($property));
    }

    public function registerAuctionHooks(): void
    {
        Auction::saving(function (Auction $auction): void {
            if ($auction->exists && array_intersect(array_keys($auction->getDirty()), Auction::SOCIAL_MATERIAL_COLUMNS) !== []) {
                $current = Auction::find($auction->id);
                if ($current?->social_review_status === 'approved'
                    && ! hash_equals((string) $current->social_review_fingerprint, $auction->socialApprovalFingerprint())) {
                    $auction->forceFill(['social_review_status' => 'pending', 'social_review_fingerprint' => null,
                        'social_reviewed_by' => null, 'social_reviewed_at' => null,
                        'social_review_reason' => 'Data material lot berubah; perlu verifikasi ulang.', 'social_cleanup_status' => 'pending']);
                }
            }
            // Existing lots default to enabled at the database layer, but new
            // Eloquent rows have not reached that default when this hook runs.
            if ($auction->social_posting_enabled === null) {
                $auction->social_posting_enabled = true;
            }

            if ($auction->social_posting_enabled) {
                $auction->social_posting_disabled_reason = null;
                $auction->social_posting_disabled_at = null;
            } elseif ($auction->isDirty('social_posting_enabled') || ! $auction->social_posting_disabled_at) {
                $auction->social_posting_disabled_at = now();
            }

            // The business only promotes affordable auction lots. Enforce this
            // on every write so manual entries and both upstream sync paths
            // cannot accidentally leave an expensive lot active.
            if ((int) $auction->harga_limit > Auction::MAX_POSTABLE_LIMIT) {
                $auction->status = Auction::STATUS_ARCHIVED;
            }
            if ($auction->exists && $auction->isDirty(['social_posting_enabled', 'status', 'harga_limit']) && ! $auction->canBePostedToSocialMedia()) {
                $auction->social_cleanup_status = 'pending';
            }

            if (empty($auction->slug)) {
                $auction->slug = Auction::generateUniqueSlug($auction->title, $auction->external_id, $auction->getKey());
            }

            // Kept here rather than expressed a second time in SQL — see the
            // column's comment in the migration that adds it.
            $auction->detail_incomplete = ! LotDetailChecklist::isComplete($auction);
        });

        Auction::saved(function (Auction $auction): void {
            if ($auction->wasChanged('social_review_status') && $auction->social_review_status === 'pending'
                && $auction->wasChanged(Auction::SOCIAL_MATERIAL_COLUMNS)) {
                $auction->socialReviews()->create(['decision' => 'pending', 'reason' => $auction->social_review_reason]);
            }
            if (config('queue.default') !== 'sync'
                && $auction->wasChanged(['social_review_status', 'social_posting_enabled', 'status', 'harga_limit']) && ! $auction->canBePostedToSocialMedia()) {
                ReconcileAuctionSocialQueue::dispatch($auction->id)->afterCommit();
            }
            if ($auction->canBePostedToSocialMedia()
                || ! $auction->wasChanged(['social_posting_enabled', 'status', 'harga_limit', 'social_review_status'])) {
                return;
            }

            // A ready/generated Buffer test is a stale publishing artefact. Mark
            // it failed immediately so its Post button cannot publish a lot an
            // admin has just disabled.
            BufferAccount::query()
                ->where('test_auction_id', $auction->id)
                ->update([
                    'test_status' => BufferAccount::TEST_STATUS_FAILED,
                    'test_error' => $auction->socialPostingBlockReason(),
                ]);
        });
    }

    public function saveAuction(Auction $auction, Closure $persist): bool
    {
        if ($auction->exists && array_intersect(array_keys($auction->getDirty()), [...Auction::SOCIAL_MATERIAL_COLUMNS, 'social_posting_enabled']) !== []) {
            return app(AuctionSocialApproval::class)->locked($auction->id,
                fn () => DB::transaction($persist));
        }

        return $persist();
    }
}
