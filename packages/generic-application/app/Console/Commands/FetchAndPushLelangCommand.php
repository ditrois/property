<?php

namespace App\Console\Commands;

use App\Services\LelangGoIdService;
use App\Services\LelangPhotoMirror;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

   
                                                                          
                                                                      
                                                                      
                                            
  
                                         
                                                            
                                                                 
  
           
                                      
                                                                            
                                                                                 
   
class FetchAndPushLelangCommand extends Command
{
    protected $signature = 'lelang:fetch-and-push
                            {--endpoint= : Override LELANG_INGEST_ENDPOINT}
                            {--token= : Override LELANG_INGEST_TOKEN}
                            {--dry-run : Fetch from lelang.go.id but do not POST upstream}
                            {--batch-size= : Override LELANG_INGEST_BATCH_SIZE (default 16)}
                            {--skip-detail : Skip the per-item detail fetch (faster, fewer fields)}
                            {--skip-photo-mirror : Do not mirror photos to S3 even if configured}';

    protected $description = 'Fetch lelang.go.id from this (Indonesian) machine and push to the Laravel Cloud app.';

    public function handle(LelangGoIdService $fetcher, LelangPhotoMirror $mirror): int
    {
        $endpoint = rtrim((string) ($this->option('endpoint') ?: config('lelang.ingest_endpoint')), '/');
        $token = (string) ($this->option('token') ?: config('lelang.ingest_token'));
        $batchSize = (int) ($this->option('batch-size') ?: config('lelang.ingest_batch_size', 16));
        $dryRun = (bool) $this->option('dry-run');
        $skipDetail = (bool) $this->option('skip-detail');
        $skipMirror = (bool) $this->option('skip-photo-mirror');
        $mirrorEnabled = (! $skipMirror) && $mirror->isEnabled();

                                                                              
                                                                                
                                                                                   
                                                                              
                                                                          
          
                                                                              
                                                                             
        if (! $dryRun && ! $skipMirror && ! $mirror->isEnabled()) {
            $this->error('Photo mirroring is configured on but unusable from here — most likely the S3 disk is not configured in this environment.');
            $this->line('Pushing upstream hotlinks would break video generation on production, which cannot reach lelang.go.id.');
            $this->line('Fix the S3 credentials, or pass --skip-photo-mirror to push hotlinks deliberately.');

            return self::FAILURE;
        }

        if (! $dryRun) {
            if ($endpoint === '' || $token === '') {
                $this->error('LELANG_INGEST_ENDPOINT and LELANG_INGEST_TOKEN must be set (or pass --endpoint and --token).');

                return self::FAILURE;
            }
        }

        $this->info('Fetcher starting…');
        $this->line('  endpoint: '.($dryRun ? '(dry-run)' : $endpoint));
        $this->line('  batch:    '.$batchSize);
        $this->line('  detail:   '.($skipDetail ? 'SKIPPED (listing fields only)' : 'enriched per item'));
        $this->line('  mirror:   '.($mirrorEnabled ? 'photos → S3' : 'OFF (hotlink upstream)'));

        $sessionId = null;
        if (! $dryRun) {
            $sessionId = $this->startSession($endpoint, $token);
            if ($sessionId === null) {
                return self::FAILURE;
            }
            $this->line('  session:  '.$sessionId);
        }

        $batch = [];
        $pages = 0;
        $totalSent = 0;
        $totalCreated = 0;
        $totalUpdated = 0;
        $itemsOnPage = 0;
        $seenIds = [];
        $pageLimit = (int) config('lelang.page_limit', 16);

        try {
            foreach ($fetcher->fetchAll() as $rawItem) {
                $itemsOnPage++;
                if ($itemsOnPage === 1) {
                    $pages++;
                }
                if ($itemsOnPage >= $pageLimit) {
                    $itemsOnPage = 0;
                }

                if (! $skipDetail) {
                    $rawItem = $this->enrichWithDetail($fetcher, $rawItem);
                }

                if ($mirrorEnabled) {
                    $rawItem = $this->mirrorPhotos($fetcher, $mirror, $rawItem);
                }

                $batch[] = $rawItem;

                if (count($batch) >= $batchSize) {
                    [$created, $updated, $batchSeen] = $this->flushBatch($endpoint, $token, $sessionId, $batch, $dryRun);
                    $totalSent += count($batch);
                    $totalCreated += $created;
                    $totalUpdated += $updated;
                    $seenIds = array_merge($seenIds, $batchSeen);
                    $batch = [];
                }
            }

            if (! empty($batch)) {
                [$created, $updated, $batchSeen] = $this->flushBatch($endpoint, $token, $sessionId, $batch, $dryRun);
                $totalSent += count($batch);
                $totalCreated += $created;
                $totalUpdated += $updated;
                $seenIds = array_merge($seenIds, $batchSeen);
            }
        } catch (ConnectionException $e) {
            $this->error('Upstream lelang.go.id connection failed: '.$e->getMessage());

            return self::FAILURE;
        } catch (\Throwable $e) {
            $this->error('Fetcher error: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $dryRun && $sessionId !== null) {
            $this->finalize($endpoint, $token, $sessionId, array_values(array_unique($seenIds)));
        }

        $this->info(sprintf(
            '[%s] pages=%d sent=%d created=%d updated=%d',
            $dryRun ? 'DRY' : 'OK',
            $pages,
            $totalSent,
            $totalCreated,
            $totalUpdated,
        ));

        return self::SUCCESS;
    }

       
                                                                      
                                                                     
                                                                                  
                                                                                 
                                                                              
                                                                     
       
    protected function mirrorPhotos(LelangGoIdService $fetcher, LelangPhotoMirror $mirror, array $item): array
    {
        if (empty($item['photos']) || ! is_array($item['photos'])) {
            return $item;
        }

        $mirrored = 0;
        $failed = 0;

        foreach ($item['photos'] as &$photo) {
            if (! is_array($photo)) {
                continue;
            }
            $fileUrl = $photo['file']['fileUrl']
                ?? $photo['fileUrl']
                ?? $photo['url']
                ?? null;
            if (! is_string($fileUrl) || $fileUrl === '') {
                continue;
            }

            $absolute = $fetcher->absolutisePhotoUrl($fileUrl);
            $s3Url = $mirror->mirror($absolute);
            if (is_string($s3Url) && $s3Url !== '') {
                                                                           
                                                                       
                if (isset($photo['file']) && is_array($photo['file'])) {
                    $photo['file']['fileUrl'] = $s3Url;
                    $photo['file']['mirrored'] = true;
                } else {
                    $photo['fileUrl'] = $s3Url;
                }
                $mirrored++;
            } else {
                $failed++;
            }
        }
        unset($photo);

        if ($mirrored > 0 || $failed > 0) {
            $this->line(sprintf('  mirrored %d / failed %d', $mirrored, $failed));
        }

        return $item;
    }

       
                                                                           
                                                                              
                                                                              
                                                               
       
    protected function enrichWithDetail(LelangGoIdService $fetcher, array $listingItem): array
    {
        $lotId = $listingItem['lotLelangId'] ?? $listingItem['id'] ?? null;
        if (! is_string($lotId) || $lotId === '') {
            return $listingItem;
        }

        try {
            $detail = $fetcher->fetchDetail($lotId);
        } catch (\Throwable $e) {
            $this->warn('  detail fetch threw for '.$lotId.': '.$e->getMessage());

            return $listingItem;
        }

        if (! is_array($detail)) {
            return $listingItem;
        }

                                                                           
                                                                          
                                                                  
        return $detail + $listingItem;
    }

    protected function startSession(string $endpoint, string $token): ?string
    {
        $response = Http::asJson()
            ->withToken($token)
            ->timeout(30)
            ->retry(3, 1000, throw: false)
            ->post($endpoint.'/api/v1/lelang/session');

        if ($response->failed()) {
            $this->error('Could not start ingest session: HTTP '.$response->status().' — '.$response->body());

            return null;
        }

        return (string) $response->json('session_id');
    }

       
                                                                                      
       
    protected function flushBatch(string $endpoint, string $token, ?string $sessionId, array $batch, bool $dryRun): array
    {
        if ($dryRun) {
            $this->line('  [DRY] would send batch of '.count($batch));

            return [0, 0, []];
        }

        $response = Http::asJson()
            ->withToken($token)
            ->timeout(60)
            ->retry(3, 2000, throw: false)
            ->post($endpoint.'/api/v1/lelang/ingest', [
                'session_id' => $sessionId,
                'items' => $batch,
            ]);

        if ($response->failed()) {
            $this->warn('  batch failed: HTTP '.$response->status().' — '.substr($response->body(), 0, 200));

            return [0, 0, []];
        }

        $created = (int) $response->json('created', 0);
        $updated = (int) $response->json('updated', 0);
        $failed = (int) $response->json('failed', 0);
        $seen = (array) $response->json('seen_external_ids', []);

        $this->line(sprintf('  batch %d items: created=%d updated=%d failed=%d', count($batch), $created, $updated, $failed));

        return [$created, $updated, $seen];
    }

       
                                             
       
    protected function finalize(string $endpoint, string $token, string $sessionId, array $seenExternalIds): void
    {
        $response = Http::asJson()
            ->withToken($token)
            ->timeout(60)
            ->retry(3, 2000, throw: false)
            ->post($endpoint.'/api/v1/lelang/finalize', [
                'session_id' => $sessionId,
                'seen_external_ids' => $seenExternalIds,
            ]);

        if ($response->failed()) {
            $this->warn('Finalize failed: HTTP '.$response->status().' — '.substr($response->body(), 0, 200));

            return;
        }

        $this->line(sprintf(
            '  finalize: created=%d updated=%d ended=%d',
            (int) $response->json('items_created', 0),
            (int) $response->json('items_updated', 0),
            (int) $response->json('items_ended', 0),
        ));
    }
}
