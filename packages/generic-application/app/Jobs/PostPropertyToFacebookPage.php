<?php

namespace App\Jobs;

use App\Jobs\Concerns\RetiredNativeSocialJob;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Compatibility tombstone for serialized jobs; native posting is retired. */
class PostPropertyToFacebookPage implements ShouldQueue
{
    use RetiredNativeSocialJob;

    public function __construct(public int $facebookPagePostId) {}
}
