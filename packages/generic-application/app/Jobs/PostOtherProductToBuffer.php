<?php

namespace App\Jobs;

use App\Exceptions\BufferQuotaPaused;
use App\Models\BufferAccount;
use App\Models\BufferPost;
use App\Models\PublicSetting;
use App\Services\BufferRateLimit;
use App\Services\BufferService;
use App\Services\OtherProducts\OtherProductContentBuilder;
use App\Services\OtherProducts\OtherProductMediaResolver;
use App\Services\PropertyVideoBuilder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Auto-post one "Produk Lain" promo reel (issues #358 / #359) for one account:
 *
 *   - jasa_pengukuran → borrow photos from a random Published Tanah/Kavlingan
 *     property and overlay the measurement-service copy.
 *   - patok_bpn       → use the bundled public/products/patok media.
 *   - jasa_kontraktor → use exactly ten public image URLs from account JSON.
 *
 * Mirrors PostPropertyToBuffer's Seratus path: build the reel, post to all
 * selected channels in one batched request, update the BufferPost tracked by
 * other_product_kind. No location tag and no SocialMediaPost mirror — there is
 * no real listing behind a promo reel.
 *
 * The pending BufferPost (with its scheduled_at) is created up-front by the
 * weekly `buffer:post-other-products` command, which staggers the produk lain
 * across the week and dispatches this job with a matching delay. This job is
 * handed that row's id and just does the work for whatever kind it carries.
 */
class PostOtherProductToBuffer implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300];

    public int $timeout = 600;

    public function __construct(public int $bufferPostId) {}

    public function handle(
        PropertyVideoBuilder $videoBuilder,
        BufferService $buffer,
        OtherProductMediaResolver $media,
    ): void {
        $bufferPost = BufferPost::find($this->bufferPostId);
        if (! $bufferPost) {
            Log::info('PostOtherProductToBuffer: post row missing, skipping', [
                'buffer_post_id' => $this->bufferPostId,
            ]);

            return;
        }

        if (in_array($bufferPost->status, [BufferPost::STATUS_POSTED, BufferPost::STATUS_HELD], true)) {
            return;
        }
        $account = BufferAccount::find($bufferPost->buffer_account_id);
        if ($account?->promote_loker_gianyar) {
            $bufferPost->update([
                'status' => BufferPost::STATUS_HELD,
                'processing_stage' => 'loker_only',
                'error_message' => 'Loker Gianyar-only account; previously queued service promotion held.',
            ]);

            return;
        }
        if ($account && ! $account->is_active) {
            $bufferPost->holdUnstartedForInactiveAccount();
            Log::info('PostOtherProductToBuffer: inactive account; no posting or replay', [
                'buffer_post_id' => $bufferPost->id,
                'buffer_account_id' => $account->id,
            ]);

            return;
        }
        if ($account && app(BufferRateLimit::class)->blockedState($account)) {
            if (! BufferRateLimit::isQuotaError($bufferPost->error_message)) {
                $this->markFailed($bufferPost, app(BufferRateLimit::class)->description($account), 'rate_limited', deferReport: true);
            }

            return;
        }

        $bufferPost->fill([
            'status' => BufferPost::STATUS_PENDING,
            'processing_stage' => 'validation',
            'attempt_count' => $bufferPost->attempt_count + 1,
            'started_at' => $bufferPost->started_at ?? now(),
            'failed_at' => null,
            'channel_results' => null,
        ])->save();

        $account = BufferAccount::find($bufferPost->buffer_account_id);
        if (! $account || ! $account->is_active) {
            $this->markFailed($bufferPost, 'account inactive or missing', 'validation');
            Log::info('PostOtherProductToBuffer: account inactive/missing, skipping', [
                'buffer_post_id' => $bufferPost->id,
                'buffer_account_id' => $bufferPost->buffer_account_id,
            ]);

            return;
        }

        $channelIds = $account->getSelectedChannelIds();
        if (empty($channelIds)) {
            $this->markFailed($bufferPost, 'no channels selected', 'validation');
            Log::info('PostOtherProductToBuffer: no channels selected, skipping', [
                'buffer_account_id' => $account->id,
            ]);

            return;
        }

        $kind = $bufferPost->other_product_kind;
        $property = null;
        $contractorImages = [];

        // Resolve the source media; mark the post failed if the prerequisites
        // aren't met (e.g. no Tanah property with photos) so the empty pending
        // row doesn't linger.
        if ($kind === BufferAccount::PRODUCT_JASA_PENGUKURAN) {
            $property = $media->jasaPengukuranProperty();
            if (! $property) {
                $this->markFailed($bufferPost, 'no eligible Tanah/Kavlingan property', 'content_selection');
                Log::info('PostOtherProductToBuffer: no eligible Tanah/Kavlingan property', [
                    'buffer_account_id' => $account->id,
                ]);

                return;
            }
            $bufferPost->property_id = $property->id;
            $bufferPost->save();
        } elseif ($kind === BufferAccount::PRODUCT_JASA_KONTRAKTOR) {
            $contractorImages = $media->jasaKontraktorImages(
                PublicSetting::valueFor(PublicSetting::JASA_KONTRAKTOR_IMAGES),
            );
            if ($contractorImages === []) {
                $this->markFailed($bufferPost, 'Public Settings Jasa Kontraktor JSON must contain exactly 10 unique public image URLs', 'content_selection');

                return;
            }
        } elseif ($kind !== BufferAccount::PRODUCT_PATOK_BPN) {
            $this->markFailed($bufferPost, "unknown product kind: {$kind}", 'content_selection');
            Log::warning('PostOtherProductToBuffer: unknown product kind', [
                'buffer_account_id' => $account->id,
                'product_kind' => $kind,
            ]);

            return;
        }

        try {
            $bufferPost->update(['processing_stage' => 'media_generation']);
            $videoKey = match ($kind) {
                BufferAccount::PRODUCT_JASA_PENGUKURAN => $videoBuilder->buildForJasaPengukuran(
                    $property,
                    $account->whatsapp_number,
                    $account->watermark_text,
                    $account->audio_category,
                ),
                BufferAccount::PRODUCT_JASA_KONTRAKTOR => $videoBuilder->buildForJasaKontraktor(
                    $contractorImages,
                    $account->whatsapp_number,
                    $account->watermark_text,
                    $account->audio_category,
                ),
                default => $videoBuilder->buildForPatok(
                    $account->whatsapp_number,
                    $account->watermark_text,
                    $account->audio_category,
                ),
            };
            $bufferPost->video_s3_key = $videoKey;
            $bufferPost->processing_stage = 'buffer_api';
            $bufferPost->save();

            // Unsigned public URL — PropertyVideoBuilder uploads with 'public'
            // ACL so Buffer can fetch without auth (see PostPropertyToBuffer).
            $videoUrl = media_url($videoKey);
            $caption = OtherProductContentBuilder::caption($kind, $account->whatsapp_number);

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
            $results = $buffer->createPostBatch($account, $posts);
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

                Log::info('PostOtherProductToBuffer: posted', [
                    'buffer_account_id' => $account->id,
                    'product_kind' => $kind,
                    'channels_succeeded' => count($postedIds),
                    'channels_failed' => count($errors),
                ]);

                return;
            }

            throw new \RuntimeException(implode(' | ', $errors) ?: 'createPost returned no ids');
        } catch (\Throwable $e) {
            $this->markFailed($bufferPost, $e->getMessage(), deferReport: true);
            Log::warning('PostOtherProductToBuffer: failed', [
                'buffer_account_id' => $account->id,
                'product_kind' => $kind,
                'error' => $e->getMessage(),
            ]);
            if ($e instanceof BufferQuotaPaused) {
                return;
            }
            if (BufferRateLimit::isQuotaError($e->getMessage())) {
                $bufferPost->reportFailure();

                return;
            }
            throw $e;
        }
    }

    /**
     * The queue is done, so this post really is lost — see the sibling hook in
     * PostPropertyToBuffer for why the earlier attempts stayed quiet.
     */
    public function failed(\Throwable $exception): void
    {
        $post = BufferPost::find($this->bufferPostId);
        if (! $post || in_array($post->status, [BufferPost::STATUS_POSTED, BufferPost::STATUS_HELD], true)) {
            return;
        }

        if (blank($post->error_message)) {
            $this->markFailed($post, $exception->getMessage(), deferReport: true);
        }

        $post->reportFailure();
    }

    /**
     * @param  bool  $deferReport  True when this save is not the last word on
     *                             the post — the caller either rethrows for
     *                             another attempt or files the issue itself.
     */
    private function markFailed(
        BufferPost $bufferPost,
        string $reason,
        ?string $stage = null,
        bool $deferReport = false,
    ): void {
        $bufferPost->deferFailureReport = $deferReport;

        $bufferPost->fill([
            'status' => BufferPost::STATUS_FAILED,
            'processing_stage' => $stage ?? $bufferPost->processing_stage ?? 'unknown',
            'error_message' => mb_substr($reason, 0, 1000),
            'failed_at' => now(),
        ])->save();

        $bufferPost->deferFailureReport = false;
    }
}
