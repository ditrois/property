<?php

namespace App\Jobs\Concerns;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Keep old serialized queue payloads inert without restoring a native provider. */
trait RetiredNativeSocialJob
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 30;

    public int $backoff = 0;

    public function handle(): void
    {
        // Do not load accounts, update history, render, dispatch, or call any API.
        // Deployment does not consume/retry the backlog; existing workers stay as configured.
    }
}
