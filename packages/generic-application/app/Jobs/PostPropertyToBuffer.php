<?php

namespace App\Jobs;

use App\Exceptions\AuctionPostingNotApproved;
use App\Exceptions\BufferQuotaPaused;
use App\Exceptions\LokerMediaUnavailable;
use App\Models\Auction;
use App\Models\BufferAccount;
use App\Models\BufferPost;
use App\Models\BufferPostSlot;
use App\Models\LokerGianyarListing;
use App\Models\Property;
use App\Models\ReadyVideoDelivery;
use App\Services\BufferCaptionBuilder;
use App\Services\BufferPropertyDailyPool;
use App\Services\BufferPropertySelector;
use App\Services\BufferRateLimit;
use App\Services\BufferService;
use App\Services\Lelang\AuctionSelector;
use App\Services\Lelang\AuctionSocialApproval;
use App\Services\Lelang\LelangCaptionBuilder;
use App\Services\OtherProducts\OtherProductContentBuilder;
use App\Services\OtherProducts\OtherProductMediaResolver;
use App\Services\PropertyVideoBuilder;
use App\Services\ReadyVideos\VideoBudget;
use App\Services\SeratusArt\SeratusArtContentBuilder;
use App\Services\SeratusArt\SeratusProductRepository;
use App\Services\SocialMediaPostMirror;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

   
                                            
                                         
                                                                           
                                                                     
                                                                            
                                                 
                                                                 
                                                                          
                                                       
  
                                                                             
                                                                               
                                                                     
   
class PostPropertyToBuffer implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

       
                                                 
      
                                                                         
                                                                            
                                                                          
                                                             
      
                           
       
    public array $backoff = [60, 300];

       
                                                                           
                                                                             
                                                            
       
    public int $timeout = 600;

       
                                                                           
                                                        
      
                                                                              
       
    private ?array $previousAttempt = null;

    public function __construct(public int $slotId) {}

                                                                                           
    public function middleware(): array
    {
        $account = BufferPostSlot::with('bufferAccount')->find($this->slotId)?->bufferAccount;
        if ($account?->promote_loker_gianyar) {
                                                                                        
            return [(new WithoutOverlapping('buffer-property-account:'.$account->id))->shared()->releaseAfter(660)->expireAfter(660)];
        }
        if (! $account || $account->promote_master_cpns || $account->promote_jasa_drone
            || $account->promote_sosmed_kos || $account->promote_lelang || $account->isSeratusArt()) {
            return [];
        }

                                                                                  
        return [(new WithoutOverlapping(app(BufferPropertyDailyPool::class)->lockKey($account)))
            ->shared()->releaseAfter(660)->expireAfter(660)];
    }

    public function handle(
        BufferPropertySelector $selector,
        PropertyVideoBuilder $videoBuilder,
        BufferService $buffer,
        SocialMediaPostMirror $mirror,
    ): void {
        $slot = BufferPostSlot::with('bufferAccount')->find($this->slotId);
        if (! $slot) {
            Log::warning('PostPropertyToBuffer: slot vanished', ['slot_id' => $this->slotId]);

            return;
        }
        $account = $slot->bufferAccount;
        $existingPost = $slot->bufferPost;
        if (in_array($existingPost?->status, [BufferPost::STATUS_POSTED, BufferPost::STATUS_HELD], true)) {
            return;
        }
                                                                                
                                                                                 
        if ($existingPost?->loker_gianyar_listing_id) {
            if ($existingPost->processing_stage === 'buffer_api') {
                $this->holdLokerPost($existingPost, 'Previous Buffer submission has an uncertain outcome; no automatic resend.');

                return;
            }
            if ($existingPost->processing_stage === 'buffer_result'
                && collect($existingPost->channel_results ?? [])->whereNotNull('postId')->isNotEmpty()) {
                $this->completeLokerPost($existingPost, $existingPost->channel_results);

                return;
            }
        }
        if ($account && ! $account->is_active) {
            $post = $existingPost;
            if (! $post) {
                $post = BufferPost::create([
                    'buffer_account_id' => $account->id,
                    'status' => BufferPost::STATUS_PENDING,
                    'scheduled_at' => $slot->scheduled_at,
                ]);
                $slot->update(['buffer_post_id' => $post->id]);
            }
            $post->holdUnstartedForInactiveAccount();
            Log::info('PostPropertyToBuffer: inactive account; no posting or replay', [
                'slot_id' => $slot->id,
                'buffer_post_id' => $post->id,
                'buffer_account_id' => $account->id,
            ]);

            return;
        }
                                                                              
                                                                               
        if ($account && $existingPost?->processing_stage === 'buffer_api'
            && app(BufferPropertyDailyPool::class)->accountIds($account) !== null) {
            $existingPost->update(['status' => BufferPost::STATUS_HELD, 'processing_stage' => 'uncertain_submission',
                'error_message' => trim(($existingPost->error_message ?? '')."\nHasil pengiriman sebelumnya belum pasti; rekonsiliasi exact post, jangan kirim ulang.")]);

            return;
        }
        if ($account && ($pause = app(BufferRateLimit::class)->blockedState($account))) {
                                                                              
                                                                          
                                                                    
            if (! $existingPost || ! BufferRateLimit::isQuotaError($existingPost->error_message)) {
                $bufferPost = $existingPost ?? $this->beginAttempt($slot);
                $this->markFailed(
                    $bufferPost,
                    app(BufferRateLimit::class)->description($account),
                    'rate_limited',
                    deferReport: true,
                );
            }
            Log::info('PostPropertyToBuffer: skipped account during API quota pause', [
                'buffer_account_id' => $account->id,
                'slot_id' => $slot->id,
                'blocked_until' => $pause['until'],
            ]);

            return;
        }
        $bufferPost = $this->beginAttempt($slot);
        if (! $account || ! $account->is_active) {
            $this->markFailed($bufferPost, 'account inactive or missing', 'validation');
            Log::info('PostPropertyToBuffer: account inactive, skipping', [
                'slot_id' => $slot->id,
                'buffer_account_id' => $account?->id,
            ]);

            return;
        }
        $channelIds = $account->getSelectedChannelIds();
        if (empty($channelIds)) {
            $this->markFailed($bufferPost, 'no channels selected', 'validation');
            Log::info('PostPropertyToBuffer: no channels selected, skipping', [
                'buffer_account_id' => $account->id,
            ]);

            return;
        }

                                                                           
                                                                              
                                   
        if ($account->promote_loker_gianyar || $bufferPost->loker_gianyar_listing_id) {
            $this->handleLokerGianyar($bufferPost, $account, $channelIds, $videoBuilder, $buffer);

            return;                                                             
        }

        if ($account->promote_master_cpns) {
            $this->handleMasterCpns($bufferPost, $account, $channelIds, $buffer);

            return;
        }

                                                                               
                                                                               
                                                        
        if ($account->promote_jasa_drone) {
            $this->handleJasaDrone($bufferPost, $account, $channelIds, $videoBuilder, $buffer);

            return;
        }

                                                                               
                                                                              
                                                                    
        if ($account->promote_sosmed_kos) {
            $this->handleSosmedKos($bufferPost, $account, $channelIds, $videoBuilder, $buffer);

            return;
        }

                                                                            
                                                                                
                            
        if ($account->promote_lelang) {
            $this->handleLelang($bufferPost, $account, $channelIds, $videoBuilder, $buffer);

            return;
        }

                                                                              
        if ($account->isSeratusArt()) {
            $this->handleSeratusArt($bufferPost, $account, $channelIds, $videoBuilder, $buffer);

            return;
        }

        if (ReadyVideoDelivery::where('buffer_account_id', $account->id)->whereIn('status', ['uncertain', 'submitting'])->exists()
            || app(VideoBudget::class)->dailyFull($account)) {
            $bufferPost->update(['status' => BufferPost::STATUS_HELD, 'processing_stage' => 'daily_budget',
                'error_message' => 'Batas posting harian tercapai atau ada video siap posting yang hasilnya belum pasti. Tidak ada replay.']);

            return;
        }
        try {
            $pool = app(BufferPropertyDailyPool::class);
            $property = $selector->pick($account, $bufferPost->id);
            if ($property) {
                $pool->assertAvailable($account, [$property->id], $bufferPost->id);
            }
        } catch (\DomainException $e) {
            $bufferPost->update(['status' => BufferPost::STATUS_HELD, 'processing_stage' => 'daily_budget',
                'error_message' => $e->getMessage()]);

            return;
        }
        if (! $property) {
            if ($pool->accountIds($account) !== null) {
                $bufferPost->update(['status' => BufferPost::STATUS_HELD, 'processing_stage' => 'daily_budget',
                    'error_message' => 'Tidak ada slot properti aman pada pool harian gabungan; tidak ada replay atau perluasan target.']);

                return;
            }
            $this->markFailed($bufferPost, 'no eligible property', 'content_selection');
            Log::info('PostPropertyToBuffer: no eligible property', [
                'buffer_account_id' => $account->id,
            ]);

            return;
        }

        $bufferPost->fill([
            'property_id' => $property->id,
            'processing_stage' => 'media_generation',
        ])->save();

        try {
            $buildVideo = fn () => $videoBuilder->build(
                $property,
                $account->whatsapp_number,
                $account->watermark_text,
                $account->audio_category,
                $account->hide_price || $property->hide_price,
            );
                                                                               
            $videoKey = $property->hide_price ? $buildVideo() : $this->reuseOrBuild($bufferPost, $buildVideo);
            if ((bool) $property->fresh()->hide_price !== (bool) $property->hide_price) {
                throw new \RuntimeException('Property price visibility changed during rendering; regenerate before posting.');
            }
            if ($pool->accountIds($account) !== null) {
                if ($property->fresh()?->status !== 'Published') {
                    throw new \DomainException('Status sumber berubah saat render; tidak ada publikasi.');
                }
                $pool->assertAvailable($account, [$property->id], $bufferPost->id);
            }
            $bufferPost->video_s3_key = $videoKey;
            $bufferPost->processing_stage = 'buffer_api';
            $bufferPost->save();

                                                                               
                                                                             
                                                                           
                                                               
            $videoUrl = media_url($videoKey);
            $caption = $this->buildCaption($property, $account->whatsapp_number, $account->hide_price || $property->hide_price);

                                                                            
                                                                          
                                                                            
                                                                           
                                                                              
            $serviceByChannel = $buffer->resolveChannelServices($account);
            $locationTag = BufferCaptionBuilder::kabupatenLabel($property);
            $posts = array_map(
                fn ($channelId) => [
                    'channelId' => $channelId,
                    'text' => $caption,
                    'videoUrl' => $videoUrl,
                    'now' => true,
                    'channelService' => $serviceByChannel[$channelId] ?? null,
                    'locationTag' => $locationTag,
                ],
                $channelIds,
            );
            $results = $this->postBatch($buffer, $account, $bufferPost, $posts);
            $bufferPost->channel_results = $results;
            $bufferPost->save();
            $postedIds = [];
            $errors = [];
            foreach ($results as $r) {
                if ($r['postId'] !== null) {
                    $postedIds[] = $r['postId'];
                } else {
                    $errors[] = "{$r['channelId']}: ".$r['error'];
                }
            }

            if (! empty($postedIds)) {
                $bufferPost->fill([
                    'status' => BufferPost::STATUS_POSTED,
                    'buffer_update_id' => $postedIds[0],
                    'posted_at' => now(),
                    'failed_at' => null,
                    'processing_stage' => 'completed',
                    'error_message' => empty($errors)
                        ? null
                        : 'partial: '.mb_substr(implode(' | ', $errors), 0, 900),
                ])->save();

                Log::info('PostPropertyToBuffer: posted', [
                    'buffer_account_id' => $account->id,
                    'property_id' => $property->id,
                    'channels_succeeded' => count($postedIds),
                    'channels_failed' => count($errors),
                ]);

                                                                            
                                                                         
                                                                           
                $mirror->mirror($property, $account, $results, $serviceByChannel);

                return;
            }

                                                                              
                                                    
            throw new \RuntimeException(implode(' | ', $errors) ?: 'createPost returned no ids');
        } catch (\Throwable $e) {
            $this->markFailed($bufferPost, $e->getMessage(), deferReport: true);
            Log::warning('PostPropertyToBuffer: failed', [
                'buffer_account_id' => $account->id,
                'property_id' => $property->id,
                'error' => $e->getMessage(),
            ]);
            if (! $this->stopForQuota($bufferPost, $e)) {
                throw $e;
            }
        }
    }

    protected function buildCaption(Property $property, ?string $whatsappNumber = null, bool $hidePrice = false): string
    {
        return BufferCaptionBuilder::build($property, $whatsappNumber, $hidePrice);
    }

       
                                                                          
      
                                              
       
    protected function handleLokerGianyar(
        BufferPost $bufferPost,
        BufferAccount $account,
        array $channelIds,
        PropertyVideoBuilder $videoBuilder,
        BufferService $buffer,
    ): void {
                                                                               
        $previousListingId = $bufferPost->loker_gianyar_listing_id;
        $listing = $previousListingId
            ? LokerGianyarListing::find($bufferPost->loker_gianyar_listing_id)
            : LokerGianyarListing::query()->postable()->mediaAvailable()
                ->select('loker_gianyar_listings.*')
                ->leftJoinSub(BufferPost::query()->select('loker_gianyar_listing_id')->selectRaw('MAX(posted_at) AS last_posted_at')
                    ->where('buffer_account_id', $account->id)->where('status', BufferPost::STATUS_POSTED)
                    ->groupBy('loker_gianyar_listing_id'), 'history',
                    fn ($join) => $join->on('history.loker_gianyar_listing_id', '=', 'loker_gianyar_listings.id'))
                ->orderByRaw('CASE WHEN history.last_posted_at IS NULL THEN 0 ELSE 1 END')
                ->orderBy('history.last_posted_at')->inRandomOrder()->first();

        if (! $previousListingId) {
                                                                                        
                                                                                    
            $bufferPost->channel_results = null;
            $this->previousAttempt = null;
        }

        $bufferPost->fill([
            'property_id' => null,
            'auction_id' => null,
            'seratus_product_kode' => null,
            'other_product_kind' => BufferAccount::PRODUCT_LOKER_GIANYAR,
            'loker_gianyar_listing_id' => $listing?->id ?? $bufferPost->loker_gianyar_listing_id,
            'video_s3_key' => $previousListingId ? $bufferPost->video_s3_key : null,
        ])->save();

        if ($previousListingId && ($this->previousAttempt['stage'] ?? null) === 'buffer_result'
            && collect($bufferPost->channel_results ?? [])->whereNotNull('postId')->isNotEmpty()) {
            $this->completeLokerPost($bufferPost, $bufferPost->channel_results);

            return;                                                              
        }
        if ($previousListingId && ($this->previousAttempt['stage'] ?? null) === 'buffer_api') {
            $this->holdLokerPost($bufferPost, 'Previous Buffer submission has an uncertain outcome; review the exact occurrence before any retry.');

            return;
        }
        if (! $listing?->isPostable() || ! $account->promote_loker_gianyar) {
            $this->holdLokerPost($bufferPost, 'No unexpired Loker Gianyar listing; no fallback posting.');

            return;
        }
        if (! LokerGianyarListing::query()->mediaAvailable()->whereKey($listing->id)->exists()) {
            $this->holdLokerPost($bufferPost, 'Vacancy poster is cooling down after a media failure.');

            return;
        }

        try {
            $images = $listing->images;
            $audioCategory = $account->audio_category;
            $prefix = 'loker_'.$listing->id.'_a'.$account->id.'_'.substr(hash('sha256', json_encode([$images, $audioCategory])), 0, 16);
            $previousKey = $this->previousAttempt['video_s3_key'] ?? null;
            if ($previousKey && ! str_starts_with(basename($previousKey), $prefix.'_')) {
                $this->previousAttempt = null;
            }
            $bufferPost->update(['processing_stage' => 'media_generation']);
            $videoKey = $this->reuseOrBuild($bufferPost, fn () => $videoBuilder->buildForLokerGianyar($images, $prefix, $audioCategory));
            $bufferPost->update(['video_s3_key' => $videoKey]);
            $services = $buffer->resolveChannelServices($account);
                                                                             
            $listing = $listing->fresh();
            $account = $account->fresh();
            if (! $listing?->isPostable() || ! $account?->is_active || ! $account->promote_loker_gianyar) {
                $this->holdLokerPost($bufferPost, 'Vacancy expired/deleted or Loker account disabled before posting.');

                return;
            }
            if ($listing->images !== $images || $account->audio_category !== $audioCategory) {
                $this->holdLokerPost($bufferPost, 'Vacancy media changed during rendering; no stale video submitted.');

                return;
            }
            $channelIds = array_values(array_intersect($channelIds, $account->getSelectedChannelIds()));
            if ($channelIds === []) {
                $this->holdLokerPost($bufferPost, 'Selected channels were revoked during rendering.');

                return;
            }

            $posts = [];
            foreach ($channelIds as $channelId) {
                $service = strtolower($services[$channelId] ?? '');
                $posts[] = [
                    'lokerGianyarListingId' => $listing->id,
                    'channelId' => $channelId,
                    'channelService' => $service,
                    'text' => $listing->details,
                    'videoUrl' => media_url($videoKey),
                    'now' => true,
                    'locationTag' => null,
                ];
            }

            $bufferPost->update(['processing_stage' => 'buffer_api']);
                                                                                
            $results = $buffer->createPostBatch($account, $posts);
            $bufferPost->update(['channel_results' => $results, 'processing_stage' => 'buffer_result']);
            $this->completeLokerPost($bufferPost, $results);
        } catch (\Throwable $e) {
            if ($bufferPost->processing_stage === 'buffer_api') {
                $this->holdLokerPost($bufferPost, 'Buffer outcome uncertain; no automatic resend. '.$e->getMessage());

                return;
            }
            if ($e instanceof LokerMediaUnavailable && isset($images)) {
                $listing?->pauseBrokenMedia($images);
            }
            $this->markFailed($bufferPost, $e->getMessage(), deferReport: true);
            if (! $this->stopForQuota($bufferPost, $e)) {
                throw $e;
            }
        }
    }

    private function holdLokerPost(BufferPost $post, string $reason): void
    {
        $post->update([
            'status' => BufferPost::STATUS_HELD,
            'processing_stage' => 'content_unavailable',
            'error_message' => mb_substr($reason, 0, 1000),
        ]);
    }

    private function completeLokerPost(BufferPost $post, array $results): void
    {
        $success = collect($results)->whereNotNull('postId');
        $errors = collect($results)->whereNull('postId')->map(fn ($r) => $r['channelId'].': '.$r['error'])->implode(' | ');
        if ($success->isEmpty()) {
            throw new \RuntimeException($errors ?: 'No Loker video posts accepted by Buffer.');
        }
        $post->update([
            'status' => BufferPost::STATUS_POSTED,
            'buffer_update_id' => $success->first()['postId'],
            'posted_at' => $post->posted_at ?? now(),
            'failed_at' => null,
            'processing_stage' => 'completed',
            'error_message' => $errors === '' ? null : 'partial: '.mb_substr($errors, 0, 900),
        ]);
    }

    protected function handleMasterCpns(
        BufferPost $bufferPost,
        BufferAccount $account,
        array $channelIds,
        BufferService $buffer,
    ): void {
        $imageUrl = app(OtherProductMediaResolver::class)->masterCpnsImage($account->master_cpns_json);
        if (! $imageUrl) {
            $this->markFailed($bufferPost, 'master CPNS JSON empty or invalid', 'content_selection');
            Log::info('PostPropertyToBuffer: master CPNS JSON empty/invalid, skipping', [
                'buffer_account_id' => $account->id,
            ]);

            return;
        }

        $bufferPost->fill([
            'property_id' => null,
            'other_product_kind' => BufferAccount::PRODUCT_MASTER_CPNS,
            'video_s3_key' => null,
            'processing_stage' => 'buffer_api',
        ])->save();

        try {
            $caption = OtherProductContentBuilder::caption(BufferAccount::PRODUCT_MASTER_CPNS);
            $serviceByChannel = $buffer->resolveChannelServices($account);
            $posts = array_map(
                fn ($channelId) => [
                    'channelId' => $channelId,
                    'text' => $caption,
                    'imageUrl' => $imageUrl,
                    'now' => true,
                    'channelService' => $serviceByChannel[$channelId] ?? null,
                    'locationTag' => null,
                ],
                $channelIds,
            );
            $results = $this->postBatch($buffer, $account, $bufferPost, $posts);
            $bufferPost->channel_results = $results;
            $bufferPost->save();

            $postedIds = [];
            $errors = [];
            foreach ($results as $result) {
                if ($result['postId'] !== null) {
                    $postedIds[] = $result['postId'];
                } else {
                    $errors[] = "{$result['channelId']}: ".$result['error'];
                }
            }

            if ($postedIds !== []) {
                $bufferPost->fill([
                    'status' => BufferPost::STATUS_POSTED,
                    'buffer_update_id' => $postedIds[0],
                    'posted_at' => now(),
                    'failed_at' => null,
                    'processing_stage' => 'completed',
                    'error_message' => $errors === []
                        ? null
                        : 'partial: '.mb_substr(implode(' | ', $errors), 0, 900),
                ])->save();

                Log::info('PostPropertyToBuffer: posted (master CPNS)', [
                    'buffer_account_id' => $account->id,
                    'image_url' => $imageUrl,
                    'channels_succeeded' => count($postedIds),
                    'channels_failed' => count($errors),
                ]);

                return;
            }

            throw new \RuntimeException(implode(' | ', $errors) ?: 'createPost returned no ids');
        } catch (\Throwable $e) {
            $this->markFailed($bufferPost, $e->getMessage(), deferReport: true);
            Log::warning('PostPropertyToBuffer: failed (master CPNS)', [
                'buffer_account_id' => $account->id,
                'image_url' => $imageUrl,
                'error' => $e->getMessage(),
            ]);
            if (! $this->stopForQuota($bufferPost, $e)) {
                throw $e;
            }
        }
    }

       
                                                                             
                                                                             
                                                                                  
                                                                               
                                                                             
                                                                               
                         
      
                                              
       
    protected function handleSosmedKos(
        BufferPost $bufferPost,
        BufferAccount $account,
        array $channelIds,
        PropertyVideoBuilder $videoBuilder,
        BufferService $buffer,
    ): void {
        $selection = app(OtherProductMediaResolver::class)->sosmedKosSelection($account->sosmed_kos_json);
        if (! $selection) {
            $this->markFailed($bufferPost, 'sosmed kos JSON empty or invalid', 'content_selection');
            Log::info('PostPropertyToBuffer: sosmed kos JSON empty/invalid, skipping', [
                'buffer_account_id' => $account->id,
            ]);

            return;
        }

        $bufferPost->fill([
            'property_id' => null,
            'other_product_kind' => BufferAccount::PRODUCT_SOSMED_KOS,
            'processing_stage' => 'media_generation',
        ])->save();

        try {
            $videoKey = $this->reuseOrBuild($bufferPost, fn () => $videoBuilder->buildForSosmedKos(
                $selection['images'],
                $selection['name'],
                $account->whatsapp_number,
                $account->watermark_text,
                $account->audio_category,
            ));
            $bufferPost->video_s3_key = $videoKey;
            $bufferPost->processing_stage = 'buffer_api';
            $bufferPost->save();

            $videoUrl = media_url($videoKey);
            $caption = OtherProductContentBuilder::kosCaption($selection['name'], $account->whatsapp_number);

            $serviceByChannel = $buffer->resolveChannelServices($account);
            $posts = array_map(
                fn ($channelId) => [
                    'channelId' => $channelId,
                    'text' => $caption,
                    'videoUrl' => $videoUrl,
                    'now' => true,
                    'channelService' => $serviceByChannel[$channelId] ?? null,
                    'locationTag' => null,
                ],
                $channelIds,
            );
            $results = $this->postBatch($buffer, $account, $bufferPost, $posts);
            $bufferPost->channel_results = $results;
            $bufferPost->save();

            $postedIds = [];
            $errors = [];
            foreach ($results as $r) {
                if ($r['postId'] !== null) {
                    $postedIds[] = $r['postId'];
                } else {
                    $errors[] = "{$r['channelId']}: ".$r['error'];
                }
            }

            if (! empty($postedIds)) {
                $bufferPost->fill([
                    'status' => BufferPost::STATUS_POSTED,
                    'buffer_update_id' => $postedIds[0],
                    'posted_at' => now(),
                    'failed_at' => null,
                    'processing_stage' => 'completed',
                    'error_message' => empty($errors)
                        ? null
                        : 'partial: '.mb_substr(implode(' | ', $errors), 0, 900),
                ])->save();

                Log::info('PostPropertyToBuffer: posted (sosmed kos)', [
                    'buffer_account_id' => $account->id,
                    'kos_name' => $selection['name'],
                    'channels_succeeded' => count($postedIds),
                    'channels_failed' => count($errors),
                ]);

                return;
            }

            throw new \RuntimeException(implode(' | ', $errors) ?: 'createPost returned no ids');
        } catch (\Throwable $e) {
            $this->markFailed($bufferPost, $e->getMessage(), deferReport: true);
            Log::warning('PostPropertyToBuffer: failed (sosmed kos)', [
                'buffer_account_id' => $account->id,
                'kos_name' => $selection['name'],
                'error' => $e->getMessage(),
            ]);
            if (! $this->stopForQuota($bufferPost, $e)) {
                throw $e;
            }
        }
    }

       
                                                                              
                                                                              
                                                                            
      
                                              
       
    protected function handleJasaDrone(
        BufferPost $bufferPost,
        BufferAccount $account,
        array $channelIds,
        PropertyVideoBuilder $videoBuilder,
        BufferService $buffer,
    ): void {
        $media = app(OtherProductMediaResolver::class)->jasaDroneMediaSelection($account->jasa_drone_json);
        if ($media['videos'] === [] && $media['images'] === []) {
            $this->markFailed($bufferPost, 'jasa drone JSON empty or invalid', 'content_selection');
            Log::info('PostPropertyToBuffer: jasa drone JSON empty/invalid, skipping', [
                'buffer_account_id' => $account->id,
            ]);

            return;
        }

        $bufferPost->fill([
            'property_id' => null,
            'other_product_kind' => BufferAccount::PRODUCT_JASA_DRONE,
            'processing_stage' => 'media_generation',
        ])->save();

        try {
            $videoKey = $this->reuseOrBuild($bufferPost, fn () => $videoBuilder->buildForJasaDrone(
                $media['videos'],
                $account->whatsapp_number,
                $account->watermark_text,
                $account->audio_category,
                $media['images'],
            ));
            $bufferPost->video_s3_key = $videoKey;
            $bufferPost->processing_stage = 'buffer_api';
            $bufferPost->save();

            $videoUrl = media_url($videoKey);
            $caption = OtherProductContentBuilder::caption(
                BufferAccount::PRODUCT_JASA_DRONE,
                $account->whatsapp_number,
            );

            $serviceByChannel = $buffer->resolveChannelServices($account);
            $posts = array_map(
                fn ($channelId) => [
                    'channelId' => $channelId,
                    'text' => $caption,
                    'videoUrl' => $videoUrl,
                    'now' => true,
                    'channelService' => $serviceByChannel[$channelId] ?? null,
                    'locationTag' => null,
                ],
                $channelIds,
            );
            $results = $this->postBatch($buffer, $account, $bufferPost, $posts);
            $bufferPost->channel_results = $results;
            $bufferPost->save();

            $postedIds = [];
            $errors = [];
            foreach ($results as $result) {
                if ($result['postId'] !== null) {
                    $postedIds[] = $result['postId'];
                } else {
                    $errors[] = "{$result['channelId']}: ".$result['error'];
                }
            }

            if ($postedIds !== []) {
                $bufferPost->fill([
                    'status' => BufferPost::STATUS_POSTED,
                    'buffer_update_id' => $postedIds[0],
                    'posted_at' => now(),
                    'failed_at' => null,
                    'processing_stage' => 'completed',
                    'error_message' => $errors === []
                        ? null
                        : 'partial: '.mb_substr(implode(' | ', $errors), 0, 900),
                ])->save();

                Log::info('PostPropertyToBuffer: posted (jasa drone)', [
                    'buffer_account_id' => $account->id,
                    'video_url' => $videoUrl,
                    'channels_succeeded' => count($postedIds),
                    'channels_failed' => count($errors),
                ]);

                return;
            }

            throw new \RuntimeException(implode(' | ', $errors) ?: 'createPost returned no ids');
        } catch (\Throwable $e) {
            $this->markFailed($bufferPost, $e->getMessage(), deferReport: true);
            Log::warning('PostPropertyToBuffer: failed (jasa drone)', [
                'buffer_account_id' => $account->id,
                'source_video_count' => count($media['videos']),
                'source_image_count' => count($media['images']),
                'error' => $e->getMessage(),
            ]);
            if (! $this->stopForQuota($bufferPost, $e)) {
                throw $e;
            }
        }
    }

       
                                                                               
                                                                           
                                                                            
                                                    
                                                                              
      
                                              
       
    protected function handleSeratusArt(
        BufferPost $bufferPost,
        BufferAccount $account,
        array $channelIds,
        PropertyVideoBuilder $videoBuilder,
        BufferService $buffer,
    ): void {
        $product = app(SeratusProductRepository::class)->pickForAccount($account);
        if (! $product) {
            $this->markFailed($bufferPost, 'no eligible Seratus product', 'content_selection');
            Log::info('PostPropertyToBuffer: no eligible Seratus product', [
                'buffer_account_id' => $account->id,
            ]);

            return;
        }

        $bufferPost->fill([
            'property_id' => null,
            'seratus_product_kode' => $product->id(),
            'processing_stage' => 'media_generation',
        ])->save();

        try {
            $videoKey = $this->reuseOrBuild($bufferPost, fn () => $videoBuilder->buildForSeratusProduct(
                $product,
                $account->whatsapp_number,
                $account->watermark_text,
                $account->audio_category,
            ));
            $bufferPost->video_s3_key = $videoKey;
            $bufferPost->processing_stage = 'buffer_api';
            $bufferPost->save();

            $videoUrl = media_url($videoKey);
            $caption = SeratusArtContentBuilder::caption($product, $account->whatsapp_number);

            $serviceByChannel = $buffer->resolveChannelServices($account);
            $posts = array_map(
                fn ($channelId) => [
                    'channelId' => $channelId,
                    'text' => $caption,
                    'videoUrl' => $videoUrl,
                    'now' => true,
                    'channelService' => $serviceByChannel[$channelId] ?? null,
                    'locationTag' => null,
                ],
                $channelIds,
            );
            $results = $this->postBatch($buffer, $account, $bufferPost, $posts);
            $bufferPost->channel_results = $results;
            $bufferPost->save();

            $postedIds = [];
            $errors = [];
            foreach ($results as $r) {
                if ($r['postId'] !== null) {
                    $postedIds[] = $r['postId'];
                } else {
                    $errors[] = "{$r['channelId']}: ".$r['error'];
                }
            }

            if (! empty($postedIds)) {
                $bufferPost->fill([
                    'status' => BufferPost::STATUS_POSTED,
                    'buffer_update_id' => $postedIds[0],
                    'posted_at' => now(),
                    'failed_at' => null,
                    'processing_stage' => 'completed',
                    'error_message' => empty($errors)
                        ? null
                        : 'partial: '.mb_substr(implode(' | ', $errors), 0, 900),
                ])->save();

                Log::info('PostPropertyToBuffer: posted (seratus)', [
                    'buffer_account_id' => $account->id,
                    'product_kode' => $product->id(),
                    'channels_succeeded' => count($postedIds),
                    'channels_failed' => count($errors),
                ]);

                return;
            }

            throw new \RuntimeException(implode(' | ', $errors) ?: 'createPost returned no ids');
        } catch (\Throwable $e) {
            $this->markFailed($bufferPost, $e->getMessage(), deferReport: true);
            Log::warning('PostPropertyToBuffer: failed (seratus)', [
                'buffer_account_id' => $account->id,
                'product_kode' => $product->id(),
                'error' => $e->getMessage(),
            ]);
            if (! $this->stopForQuota($bufferPost, $e)) {
                throw $e;
            }
        }
    }

       
                                                                                
                                                                               
                                                                              
                  
       
    public function failed(\Throwable $exception): void
    {
        $post = BufferPostSlot::find($this->slotId)?->bufferPost;
        if (! $post || in_array($post->status, [BufferPost::STATUS_POSTED, BufferPost::STATUS_HELD], true)) {
            return;
        }

                                                                    
                                                                               
        if (blank($post->error_message)) {
            $this->markFailed($post, $exception->getMessage(), deferReport: true);
        }

        $post->reportFailure();
    }

    private function beginAttempt(BufferPostSlot $slot): BufferPost
    {
        $post = $slot->bufferPost;

        if (! $post) {
            $post = BufferPost::create([
                'buffer_account_id' => $slot->buffer_account_id,
                'property_id' => null,
                'status' => BufferPost::STATUS_PENDING,
                'processing_stage' => 'scheduled',
                'scheduled_at' => $slot->scheduled_at,
            ]);
            $slot->update(['buffer_post_id' => $post->id]);
        }

                                                                             
                                                                              
                                                      
        $this->previousAttempt = [
            'subject' => $this->subjectOf($post),
            'video_s3_key' => $post->video_s3_key,
            'stage' => $post->processing_stage,
        ];

        if ($post->status !== BufferPost::STATUS_POSTED) {
            $post->fill([
                'status' => BufferPost::STATUS_PENDING,
                'processing_stage' => 'validation',
                'attempt_count' => $post->attempt_count + 1,
                'started_at' => $post->started_at ?? now(),
                'failed_at' => null,
                'error_message' => null,
                'channel_results' => ($post->auction_id || $post->loker_gianyar_listing_id) ? $post->channel_results : null,
                'scheduled_at' => $post->scheduled_at ?? $slot->scheduled_at,
            ])->save();
        }

        return $post;
    }

       
                                                                                
                                                                 
       
    private function subjectOf(BufferPost $post): string
    {
        return implode('|', [
            $post->property_id,
            $post->loker_gianyar_listing_id,
            $post->auction_id,
            $post->seratus_product_kode,
            $post->other_product_kind,
            $post->auction_id ? $post->auction_review_fingerprint : null,
        ]);
    }

       
                                                                              
                                                                       
      
                                                                                
                                                                                
                                                                               
                                                                          
                                                             
      
                                         
       
    private function reuseOrBuild(BufferPost $post, \Closure $build): string
    {
        $previous = $this->previousAttempt;
        $key = $previous['video_s3_key'] ?? null;

        if ($key
            && $previous['subject'] === $this->subjectOf($post)
            && media_disk()->exists($key)
        ) {
            Log::info('PostPropertyToBuffer: reusing the previous attempt\'s video', [
                'buffer_post_id' => $post->id,
                'video_s3_key' => $key,
            ]);

            return $key;
        }

        return $build();
    }

       
                                                                            
               
      
                                                       
                                                                                    
       
    private function postBatch(
        BufferService $buffer,
        BufferAccount $account,
        BufferPost $bufferPost,
        array $posts,
    ): array {
        $known = ($bufferPost->auction_id || $bufferPost->loker_gianyar_listing_id) ? collect($bufferPost->channel_results ?? [])
            ->filter(fn ($result) => filled($result['postId'] ?? null) && ! isset($result['approvalCancelledAt']) && ! isset($result['deletedAt']))
            ->pluck('postId', 'channelId')->all() : [];
        $already = $known + $this->alreadyPostedChannels($buffer, $account, $bufferPost, $posts);

        $remaining = array_values(array_filter(
            $posts,
            fn (array $p): bool => ! isset($already[(string) $p['channelId']]),
        ));

        $results = $remaining === [] ? [] : $buffer->createPostBatch($account, $remaining);

        foreach ($already as $channelId => $postId) {
            $results[] = [
                'channelId' => (string) $channelId,
                'postId' => (string) $postId,
                'error' => null,
            ];
        }

        return $results;
    }

       
                                                                             
                                                                     
      
                                                                          
                                                               
      
                                                       
                                    
       
    private function alreadyPostedChannels(
        BufferService $buffer,
        BufferAccount $account,
        BufferPost $bufferPost,
        array $posts,
    ): array {
        if (($this->previousAttempt['stage'] ?? null) !== 'buffer_api') {
            return [];
        }

        $since = $bufferPost->started_at ?? $bufferPost->created_at;
        if (! $since) {
            return [];
        }

        try {
            $found = $buffer->postedChannelsSince(
                $account,
                array_map(fn (array $p): string => (string) $p['channelId'], $posts),
                $since,
            );
        } catch (\Throwable $e) {
                                                                              
                                                                              
                       
            Log::warning('PostPropertyToBuffer: could not reconcile the previous attempt', [
                'buffer_post_id' => $bufferPost->id,
                'error' => $e->getMessage(),
            ]);

            return [];
        }

        if ($found !== []) {
            Log::info('PostPropertyToBuffer: skipping channels Buffer already posted', [
                'buffer_post_id' => $bufferPost->id,
                'channels' => array_keys($found),
            ]);
        }

        return $found;
    }

       
                                                                                  
                                                                               
                                                                            
                                                                         
       
    private function markFailed(
        BufferPost $post,
        string $reason,
        ?string $stage = null,
        bool $deferReport = false,
    ): void {
        $post->deferFailureReport = $deferReport;

        $post->fill([
            'status' => BufferPost::STATUS_FAILED,
            'processing_stage' => $stage ?? $post->processing_stage ?? 'unknown',
            'error_message' => mb_substr($reason, 0, 1000),
            'failed_at' => now(),
        ])->save();

        $post->deferFailureReport = false;
    }

       
                                       
      
                                                                                
                                                                               
                                                                            
       
    protected function handleLelang(
        BufferPost $bufferPost,
        BufferAccount $account,
        array $channelIds,
        PropertyVideoBuilder $videoBuilder,
        BufferService $buffer,
    ): void {
        $selector = app(AuctionSelector::class);
        $hasRemoteResults = collect($bufferPost->channel_results ?? [])->contains(fn ($result) => filled($result['postId'] ?? null));
        if ($bufferPost->auction_id && ($hasRemoteResults || ($this->previousAttempt['stage'] ?? null) === 'buffer_api')) {
                                                                                  
                                                                          
            $auction = Auction::find($bufferPost->auction_id);
            if (! $auction?->canBePostedToSocialMedia() || $bufferPost->auction_review_fingerprint !== $auction->social_review_fingerprint) {
                $bufferPost->forceFill(['status' => BufferPost::STATUS_HELD, 'processing_stage' => 'approval_hold',
                    'error_message' => 'Hasil Buffer lama perlu ditinjau; lot atau versi materi tidak lagi disetujui.',
                ])->save();

                return;
            }
        } else {
            $auction = $selector->pick($account);
        }

        if (! $auction) {
            $reason = $selector->reasonNoneEligible();
            $bufferPost->fill(['status' => BufferPost::STATUS_HELD, 'processing_stage' => 'approval_hold', 'error_message' => $reason])->save();
            Log::info('PostPropertyToBuffer: no eligible auction', [
                'buffer_account_id' => $account->id,
                'reason' => $reason,
                'breakdown' => $selector->ineligibilityBreakdown(),
            ]);

            return;
        }

        $reviewFingerprint = $auction->social_review_fingerprint;
        if ($bufferPost->auction_id !== $auction->id || $bufferPost->auction_review_fingerprint !== $reviewFingerprint) {
                                                                                       
            $bufferPost->video_s3_key = null;
        }
        $bufferPost->fill([
            'property_id' => null,
            'auction_id' => $auction->id,
            'auction_review_fingerprint' => $reviewFingerprint,
            'processing_stage' => 'media_generation',
        ])->save();

        try {
            $videoKey = $this->reuseOrBuild($bufferPost, fn () => $videoBuilder->buildFromSources(
                array_values((array) ($auction->photos ?? [])),
                [],
                LelangCaptionBuilder::overlayLines($auction, $account->whatsapp_number),
                $account->watermark_text,
                'lelang-'.$auction->id,
                $account->audio_category,
            ));
            $bufferPost->video_s3_key = $videoKey;
            $bufferPost->processing_stage = 'buffer_api';
            $bufferPost->save();

                                                                               
                                                                           
                                                                               
            $auction = Auction::find($auction->id);
            if (! $auction || ! $auction->canBePostedToSocialMedia()) {
                $bufferPost->forceFill([
                    'status' => BufferPost::STATUS_HELD,
                    'processing_stage' => 'approval_hold',
                    'error_message' => $auction?->socialPostingBlockReason() ?? 'Lot lelang tidak ditemukan.',
                ])->save();

                return;
            }

            $videoUrl = media_url($videoKey);
            $caption = LelangCaptionBuilder::caption($auction, $account->whatsapp_number);

            $serviceByChannel = $buffer->resolveChannelServices($account);
            $posts = array_map(
                fn ($channelId) => [
                    'channelId' => $channelId,
                    'text' => $caption,
                    'videoUrl' => $videoUrl,
                    'now' => true,
                    'channelService' => $serviceByChannel[$channelId] ?? null,
                    'locationTag' => null,
                ],
                $channelIds,
            );
            $results = app(AuctionSocialApproval::class)->publish($auction->id, function () use ($buffer, $account, $bufferPost, $posts) {
                $results = $this->postBatch($buffer, $account, $bufferPost, $posts);
                $bufferPost->channel_results = $results;
                $bufferPost->save();

                return $results;
            }, $reviewFingerprint);

            $postedIds = [];
            $errors = [];
            foreach ($results as $result) {
                if ($result['postId'] !== null) {
                    $postedIds[] = $result['postId'];
                } else {
                    $errors[] = "{$result['channelId']}: ".$result['error'];
                }
            }

            if ($postedIds !== []) {
                $bufferPost->fill([
                    'status' => BufferPost::STATUS_POSTED,
                    'buffer_update_id' => $postedIds[0],
                    'posted_at' => now(),
                    'failed_at' => null,
                    'processing_stage' => 'completed',
                    'error_message' => $errors === []
                        ? null
                        : 'partial: '.mb_substr(implode(' | ', $errors), 0, 900),
                ])->save();

                Log::info('PostPropertyToBuffer: posted (lelang)', [
                    'buffer_account_id' => $account->id,
                    'auction_id' => $auction->id,
                    'channels_succeeded' => count($postedIds),
                    'channels_failed' => count($errors),
                ]);

                return;
            }

            throw new \RuntimeException(implode(' | ', $errors) ?: 'createPost returned no ids');
        } catch (\Throwable $e) {
                                                                               
            if ($e instanceof AuctionPostingNotApproved) {
                $bufferPost->fill(['status' => BufferPost::STATUS_HELD, 'processing_stage' => 'approval_hold', 'error_message' => $e->getMessage()])->save();

                return;
            }
                                                                              
                                                                             
                                                        
            $this->markFailed($bufferPost, $e->getMessage(), deferReport: true);
            Log::warning('PostPropertyToBuffer: failed (lelang)', [
                'buffer_account_id' => $account->id,
                'auction_id' => $auction->id,
                'error' => $e->getMessage(),
            ]);

            if (! $this->stopForQuota($bufferPost, $e)) {
                throw $e;
            }
        }
    }

    private function stopForQuota(BufferPost $post, \Throwable $exception): bool
    {
        if ($exception instanceof BufferQuotaPaused) {
            return true;                                                      
        }
        if (BufferRateLimit::isQuotaError($exception->getMessage())) {
            $post->reportFailure();

            return true;
        }

        return false;
    }
}
