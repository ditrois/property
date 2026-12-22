<?php

namespace Database\Factories;

use App\Models\Auction;
use App\Models\AuctionDeal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuctionDeal>
 */
class AuctionDealFactory extends Factory
{
    protected $model = AuctionDeal::class;

    public function definition(): array
    {
        $auction = Auction::factory();

        return [
            'auction_id' => $auction,
            'buyer_name' => fake()->name(),
            'buyer_phone' => '6281'.fake()->numerify('#########'),
            'agent_user_id' => null,
            'commission_rate' => (float) config('lelang.commission_rate', 0.05),
            'upfront_fee_amount' => (int) config('lelang.upfront_fee_default', 5_000_000),
            // Agreed with the buyer, not derived: a percentage fee gives the
            // arithmetic no reason to cap the bid.
            'max_bid_amount' => fn (array $attrs) => (int) round((Auction::find($attrs['auction_id'])?->harga_limit ?? 200_000_000) * 1.2),
            'bid_status' => AuctionDeal::BID_NOT_STARTED,
            'settlement_status' => AuctionDeal::SETTLE_PENDING,
            'status' => AuctionDeal::STATUS_LEAD,
        ];
    }
}
