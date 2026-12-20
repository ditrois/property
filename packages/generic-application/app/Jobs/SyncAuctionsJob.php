<?php

namespace App\Jobs;

use App\Models\AuctionSyncLog;
use App\Services\AuctionSyncService;
use App\Services\LelangGoIdService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SyncAuctionsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public bool $dryRun = false) {}

    public function handle(LelangGoIdService $fetcher, AuctionSyncService $sync): void
    {
        $lock = Cache::lock('lelang:sync', 1800);

        if (! $lock->get()) {
            Log::info('SyncAuctionsJob skipped: another sync is already running');

            return;
        }

        try {
            $this->runSync($fetcher, $sync);
        } finally {
            $lock->release();
        }
    }

    protected function runSync(LelangGoIdService $fetcher, AuctionSyncService $sync): void
    {
        $log = AuctionSyncLog::create(['started_at' => now()]);

        $created = 0;
        $updated = 0;
        $pages = 0;
        $itemsOnPage = 0;
        $seenExternalIds = [];
        $errors = [];
        $skippedDetached = 0;
        $fetchFailed = false;

        try {
            foreach ($fetcher->fetchAll() as $rawItem) {
                $itemsOnPage++;
                if ($itemsOnPage === 1) {
                    $pages++;
                }
                if ($itemsOnPage >= (int) config('lelang.page_limit', 16)) {
                    $itemsOnPage = 0;
                }

                if ($this->dryRun) {
                    try {
                        $attrs = $fetcher->mapToAuctionAttributes($rawItem);
                        $seenExternalIds[] = $attrs['external_id'];
                    } catch (\Throwable $e) {
                        $errors[] = ['stage' => 'map', 'error' => $e->getMessage()];
                    }

                    continue;
                }

                $result = $sync->upsertOne($rawItem);
                if ($result['operation'] === 'created') {
                    $created++;
                } elseif ($result['operation'] === 'updated') {
                    $updated++;
                } elseif ($result['operation'] === 'skipped_detached') {
                    $skippedDetached++;
                } else {
                    $errors[] = ['stage' => 'upsert', 'error' => $result['error']];
                }
                if ($result['external_id']) {
                    $seenExternalIds[] = $result['external_id'];
                }
            }
        } catch (\Throwable $e) {
            $fetchFailed = true;
            $errors[] = ['stage' => 'fetch', 'error' => $e->getMessage()];
            Log::error('SyncAuctionsJob fetch error', ['error' => $e->getMessage()]);
        }

                                                                                  
                                                                                 
                                                                               
        $ended = ($this->dryRun || $fetchFailed) ? 0 : $sync->markEndedExcept($seenExternalIds);

        if ($fetchFailed) {
            Log::warning('SyncAuctionsJob skipped reconciliation after a failed fetch', [
                'items_seen' => count($seenExternalIds),
            ]);
        }

        $log->update([
            'ended_at' => now(),
            'pages_fetched' => $pages,
            'items_created' => $created,
            'items_updated' => $updated,
            'items_ended' => $ended,
            'items_skipped_detached' => $skippedDetached,
            'errors' => empty($errors) ? null : $errors,
        ]);

        Log::info('SyncAuctionsJob finished', [
            'dry_run' => $this->dryRun,
            'pages' => $pages,
            'created' => $created,
            'updated' => $updated,
            'ended' => $ended,
            'skipped_detached' => $skippedDetached,
            'fetch_failed' => $fetchFailed,
            'errors' => count($errors),
        ]);
    }
}
