<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Auction;
use App\Services\Lelang\AuctionSelector;
use App\Services\Lelang\LelangCaptionBuilder;
use App\Services\Lelang\LelangPublicLot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Publish-ready auction lots for the Facebook Marketplace planner.
 *
 * The property side of this workflow rebuilds its captions in JavaScript
 * (.github/scripts/fb-marketplace-caption.mjs). Lelang does not, and this
 * endpoint is why: the lot caption depends on parsing a free-text `alamat` into
 * its administrative chain across three spellings of "provinsi", reducing twenty
 * shapes of certificate string to a type, and a two-day lead on the published
 * deadline. Reimplementing that in a second language would have it drift, and the
 * drift would be silent — a wrong caption still posts.
 *
 * So the planner asks for the finished text. `whatsapp` is a query parameter
 * because the caption embeds the posting account's own number, and the four
 * accounts each have their own.
 *
 * Eligibility is AuctionSelector::eligibleQuery() verbatim, so a lot too close to
 * its deadline to promote on a reel is equally unavailable here.
 *
 * The response is an explicit allow-list. `nilai_jaminan`, `admin_notes`,
 * `seller_name`, `seller_phone`, `seller_address`, `kode_lot` and
 * `bukti_kepemilikan_no` are all absent, and a test asserts that.
 */
class LelangMarketplaceController extends Controller
{
    /** Facebook rejects a Marketplace listing with more than ten photos; five is the house limit. */
    private const MAX_PHOTOS = 5;

    public function eligibility(int $auction, AuctionSelector $selector): JsonResponse
    {
        $lot = $selector->eligibleQuery()->whereKey($auction)->first();

        $allowed = $lot && $lot->canBePostedToSocialMedia() && ! $this->understatesArea($lot)
            && LelangPublicLot::usablePhotos($lot, self::MAX_PHOTOS) !== [];

        return response()->json(['auction_id' => $auction, 'can_post' => $allowed, 'checked_at' => now()->toIso8601String()], 200, ['Cache-Control' => 'no-store, private']);
    }

    public function index(Request $request, AuctionSelector $selector): JsonResponse
    {
        $validated = $request->validate([
            'whatsapp' => ['required', 'string', 'max:32'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:500'],
        ]);

        $whatsapp = trim($validated['whatsapp']);

        $lots = $selector->orderedEligibleQuery()
            ->where('harga_limit', '>', 0)
            ->limit($validated['limit'] ?? 500)
            ->get()
            ->filter(fn (Auction $auction) => $auction->canBePostedToSocialMedia())
            ->reject(fn (Auction $auction) => $this->understatesArea($auction))
            ->map(fn (Auction $auction) => $this->present($auction, $whatsapp))
            // A lot whose photos are all unusable cannot be listed, and the
            // planner should never have to know why.
            ->filter(fn (array $lot) => $lot['photos'] !== [])
            ->values();

        return response()->json([
            'data' => $lots,
            'meta' => [
                'count' => $lots->count(),
                'held_for_review' => Auction::where('status', Auction::STATUS_ACTIVE)->where('social_review_status', '!=', 'approved')->count(),
                'published_deadline_lead_days' => LelangCaptionBuilder::PUBLISHED_DEADLINE_LEAD_DAYS,
            ],
        ]);
    }

    /**
     * Whether `luas` is smaller than the lot actually is.
     *
     * The sync writes the FIRST parcel's area into `luas`, so a lot sold as
     * several bidang records only part of itself. On production 18 of the 171 live
     * lots are like this, and the gap is not small: #518 stores 8_200 m² for three
     * parcels totalling 21_200. Published, that is a size 2.6 times too small and
     * — because harga_limit_per_are divides by it — a per-are price 2.6 times too
     * high, on a listing with a price field a stranger acts on.
     *
     * Held back rather than corrected here on purpose. `luas` also feeds the reel
     * captions, so computing a different area for Marketplace alone would leave
     * two published truths for one lot. The fix belongs in LelangGoIdService plus
     * a backfill; until then these lots are posted by hand.
     */
    private function understatesArea(Auction $auction): bool
    {
        $barangs = is_array($auction->barangs) ? $auction->barangs : [];

        if (count($barangs) < 2) {
            return false;
        }

        $total = 0.0;

        foreach ($barangs as $barang) {
            if (is_array($barang) && is_numeric($barang['luas'] ?? null)) {
                $total += (float) $barang['luas'];
            }
        }

        // Tolerance, not equality: the stored value is a decimal cast.
        return $total > (float) ($auction->luas ?? 0) + 0.01;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Auction $auction, string $whatsapp): array
    {
        $chain = LelangCaptionBuilder::locationChain($auction);

        return [
            'id' => (int) $auction->id,
            'slug' => $auction->slug,
            // Where the operator checks the lot and its configured photos. Never
            // goes in a caption; the issue body links it for verification only.
            'admin_url' => url('/dashboard/auctions/'.$auction->slug),
            // The official listing. A lelang buyer bids there, not with us.
            'official_url' => $auction->detail_url,
            'marketplace_title' => LelangCaptionBuilder::marketplaceTitle($auction),
            'caption' => LelangCaptionBuilder::marketplaceCaption($auction, $whatsapp),
            'harga_limit' => (int) $auction->harga_limit,
            'harga_limit_per_are' => $auction->harga_limit_per_are,
            'luas_m2' => $auction->luas === null ? null : (float) $auction->luas,
            // Most specific level first: the planner searches Facebook's location
            // picker down this list until one returns a Bali result.
            'location_chain' => $chain,
            'marketplace_location' => $chain[0] ?? 'Bali',
            'published_deadline' => LelangCaptionBuilder::publishedDeadline($auction)?->toDateString(),
            'photos' => LelangPublicLot::usablePhotos($auction, self::MAX_PHOTOS),
        ];
    }
}
