<?php

namespace App\Services;

use App\Jobs\MirrorAuctionPhotos;
use App\Models\Auction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

   
                                                 
                                                                           
                                                                                 
  
                                                                             
                        
  
                                                                               
                                                                         
  
                                                                                
                                                          
                                                                                
                                                                            
                                         
                                                                               
                                            
   
class AuctionSyncService
{
    public function __construct(
        protected LelangGoIdService $mapper,
        protected LelangPhotoMirror $photoMirror,
    ) {}

       
                                        
      
                                                                                                                      
       
    public function upsertOne(array $rawItem): array
    {
        $suppliedPhotos = is_array($rawItem['_photo_payloads'] ?? null)
            ? $rawItem['_photo_payloads']
            : [];
        unset($rawItem['_photo_payloads']);

        try {
            $attrs = $this->mapper->mapToAuctionAttributes($rawItem);
        } catch (\Throwable $e) {
            return ['operation' => 'failed', 'external_id' => null, 'error' => $e->getMessage()];
        }

                                                                                 
                                                                               
                                                                                
                                                                            
                                                      
        $sourcePhotoUrls = $this->mapper->photoUrlsFromPayload($rawItem);

        if ($suppliedPhotos !== []) {
            $mirroredBySource = [];

            foreach ($suppliedPhotos as $photo) {
                if (! is_array($photo)) {
                    continue;
                }

                $url = $photo['url'] ?? null;
                $encoded = $photo['base64'] ?? null;
                if (! is_string($url) || ! is_string($encoded)) {
                    continue;
                }

                $bytes = base64_decode($encoded, true);
                if (! is_string($bytes) || $bytes === '') {
                    continue;
                }

                $mirrored = $this->photoMirror->mirrorBytes(
                    $url,
                    $bytes,
                    is_string($photo['content_type'] ?? null) ? $photo['content_type'] : null,
                );

                if (is_string($mirrored) && $mirrored !== '') {
                    $mirroredBySource[$url] = $mirrored;
                }
            }

            if ($mirroredBySource !== []) {
                $attrs['photos'] = array_map(
                    fn ($url) => is_string($url) ? ($mirroredBySource[$url] ?? $url) : $url,
                    is_array($attrs['photos'] ?? null) ? $attrs['photos'] : [],
                );
            }
        }

                                                                                 
                                                                           
        $existing = Auction::query()->where('external_id', $attrs['external_id'])->first();

        if ($existing && ! $existing->isFromUpstream()) {
                                                                               
                                                                             
            return ['operation' => 'skipped_detached', 'external_id' => $attrs['external_id'], 'error' => null];
        }

        if ($existing) {
            [$attrs['photos'], $unmirrored] = $this->resolvePhotos(
                is_array($attrs['photos'] ?? null) ? $attrs['photos'] : [],
                is_array($existing->photos) ? $existing->photos : [],
            );

            if ($this->hasUnmirroredSourcePhotos($sourcePhotoUrls, $attrs['photos'])) {
                return $this->mediaMirrorFailure($attrs['external_id'], count($sourcePhotoUrls), $existing->id);
            }

            $existing->fill($attrs + [
                'last_synced_at' => now(),
                'source' => Auction::SOURCE_UPSTREAM,
            ]);
            $existing->status = Auction::STATUS_ACTIVE;
            $existing->save();

            $this->queueRetryForUnmirrored($existing, $unmirrored);

            return ['operation' => 'updated', 'external_id' => $attrs['external_id'], 'error' => null];
        }

        [$attrs['photos'], $unmirrored] = $this->resolvePhotos(
            is_array($attrs['photos'] ?? null) ? $attrs['photos'] : [],
            [],
        );

        if ($this->hasUnmirroredSourcePhotos($sourcePhotoUrls, $attrs['photos'])) {
            return $this->mediaMirrorFailure($attrs['external_id'], count($sourcePhotoUrls));
        }

        $created = Auction::create($attrs + [
            'last_synced_at' => now(),
            'status' => Auction::STATUS_ACTIVE,
            'source' => Auction::SOURCE_UPSTREAM,
        ]);

        $this->queueRetryForUnmirrored($created, $unmirrored);

        return ['operation' => 'created', 'external_id' => $attrs['external_id'], 'error' => null];
    }

       
                                                   
                                                
       
    protected function hasUnmirroredSourcePhotos(array $sourcePhotoUrls, array $storedPhotos): bool
    {
        return $sourcePhotoUrls !== [] && $storedPhotos === [];
    }

                                                                                 
    protected function mediaMirrorFailure(string $externalId, int $sourcePhotoCount, ?int $auctionId = null): array
    {
        $error = sprintf(
            'Upstream listed %d photo(s), but none could be mirrored to durable storage; the auction was left unchanged.',
            $sourcePhotoCount,
        );

        Log::warning('auction.photos_rejected_without_mirror', [
            'auction_id' => $auctionId,
            'external_id' => $externalId,
            'source_photo_count' => $sourcePhotoCount,
        ]);

        return ['operation' => 'failed', 'external_id' => $externalId, 'error' => $error];
    }

       
                                                                       
      
                                                                           
                                                                                    
                                                                                  
                                                                  
      
                                                                                
                                                                               
      
                                                                                   
                                                                                     
                                                 
      
                                            
                                            
                                                                  
       
    protected function resolvePhotos(array $incoming, array $existing): array
    {
        $preferred = $this->photoMirror->preferMirrored($incoming, $existing);

        if (! $this->photoMirror->isEnabled() || ! config('lelang.mirror_on_sync', true)) {
            return [$preferred, []];
        }

        $result = $this->photoMirror->mirrorAll($preferred);

        return [$result['photos'], $result['unmirrored']];
    }

       
                                              
       
    protected function queueRetryForUnmirrored(Auction $auction, array $unmirrored): void
    {
        if ($unmirrored === []) {
            return;
        }

        Log::warning('auction.photos_unmirrored', [
            'auction_id' => $auction->id,
            'count' => count($unmirrored),
        ]);

        try {
            MirrorAuctionPhotos::dispatch($auction->id);
        } catch (\Throwable $e) {
                                                                                   
                                                                       
            Log::warning('auction.mirror_dispatch_failed', [
                'auction_id' => $auction->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

       
                                                                                                                                                                               
       
    public function upsertBatch(array $rawItems): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'skipped_detached' => 0, 'failed' => 0];
        $seen = [];
        $errors = [];

        foreach ($rawItems as $item) {
            $result = $this->upsertOne($item);
            $counts[$result['operation']]++;

            if ($result['external_id']) {
                                                                             
                                                              
                $seen[] = $result['external_id'];
            }

            if ($result['operation'] === 'failed') {
                $errors[] = [
                    'external_id' => $result['external_id'],
                    'error' => $result['error'] ?? 'unknown',
                ];
            }
        }

        return $counts + [
            'seen_external_ids' => $seen,
            'errors' => $errors,
        ];
    }

       
                                                         
      
                                                                                 
                                                                            
                                                                               
                                                                     
      
                                                   
       
    public function markEndedExcept(array $seenExternalIds): int
    {
        return DB::transaction(function () use ($seenExternalIds) {
            return Auction::query()
                ->fromUpstream()
                ->where('status', Auction::STATUS_ACTIVE)
                ->when($seenExternalIds !== [], fn ($q) => $q->whereNotIn('external_id', $seenExternalIds))
                ->where(function ($q) {
                    $q->whereNull('tanggal_lelang')
                        ->orWhere('tanggal_lelang', '<', now());
                })
                ->update(['status' => Auction::STATUS_ENDED]);
        });
    }
}
