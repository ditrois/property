<?php

namespace App\Console\Commands;

use App\Jobs\SyncAuctionsJob;
use App\Models\AuctionSyncLog;
use App\Services\AuctionSyncService;
use App\Services\LelangGoIdService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class SyncAuctionsFromLelangGoId extends Command
{
    protected $signature = 'lelang:sync
                            {--dry-run : Fetch and report counts without writing to DB}
                            {--queue : Dispatch as a queued job instead of running inline}
                            {--dump : Fetch page 1 only and dump the raw payload + first mapped item to storage/app/lelang/sample-<ts>.json (no DB writes)}';

    protected $description = 'Sync auction lots from lelang.go.id into local auctions table.';

    public function handle(LelangGoIdService $service, AuctionSyncService $sync): int
    {
        if ($this->option('dump')) {
            return $this->runDump($service);
        }

        $dryRun = (bool) $this->option('dry-run');

        if ($this->option('queue')) {
            SyncAuctionsJob::dispatch($dryRun);
            $this->info('SyncAuctionsJob dispatched to queue (dry_run='.($dryRun ? 'yes' : 'no').').');

            return self::SUCCESS;
        }

        (new SyncAuctionsJob($dryRun))->handle($service, $sync);

        $log = AuctionSyncLog::query()->latest('id')->first();
        if ($log) {
            $this->info(sprintf(
                '[%s] pages=%d created=%d updated=%d ended=%d errors=%d',
                $dryRun ? 'DRY' : 'OK',
                $log->pages_fetched,
                $log->items_created,
                $log->items_updated,
                $log->items_ended,
                is_array($log->errors) ? count($log->errors) : 0
            ));
        }

        return self::SUCCESS;
    }

    protected function runDump(LelangGoIdService $service): int
    {
        try {
            $page = $service->fetchPage(1);
        } catch (\Throwable $e) {
            $this->error('Fetch failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $firstItem = $page['items'][0] ?? null;
        $mapped = $firstItem ? $service->mapToAuctionAttributes($firstItem) : null;

        $payload = [
            'fetched_at' => now()->toIso8601String(),
            'envelope' => [
                'last_page' => $page['last_page'] ?? null,
                'total' => $page['total'] ?? null,
                'item_count' => count($page['items']),
            ],
            'first_item_raw' => $firstItem,
            'first_item_mapped' => $mapped,
            'all_keys_present_on_first_item' => $firstItem ? array_keys($firstItem) : [],
        ];

        $filename = 'lelang/sample-'.now()->format('Ymd-His').'.json';
        Storage::disk('local')->put($filename, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $this->info('Dumped to: storage/app/'.$filename);
        $this->line('Envelope last_page='.($page['last_page'] ?? 'null').' total='.($page['total'] ?? 'null').' items='.count($page['items']));

        if ($firstItem) {
            $this->line('Top-level keys on first item: '.implode(', ', array_keys($firstItem)));
            $this->line('Mapped external_id: '.($mapped['external_id'] ?? '?'));
            $this->line('Mapped title:       '.($mapped['title'] ?? '?'));
            $this->line('Mapped harga_limit: '.($mapped['harga_limit'] ?? '?'));
            if (empty($mapped['title']) || $mapped['title'] === 'Lot Lelang') {
                $this->warn('WARN: title fell back to default — field mapping likely needs updating.');
            }
        } else {
            $this->warn('No items in response.');
        }

        return self::SUCCESS;
    }
}
