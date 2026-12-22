<?php

namespace App\PrivateRuntime\Catalogue;

use App\Contracts\BuyerMatchQueue;
use App\Jobs\MatchNewBuyerToProperties;

final class OperationalBuyerMatchQueue implements BuyerMatchQueue
{
    public function queueNewBuyer(int $buyerId): void
    {
        MatchNewBuyerToProperties::dispatch(buyerId: $buyerId)->afterCommit();
    }
}
