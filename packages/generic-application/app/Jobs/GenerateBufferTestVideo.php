<?php

namespace App\Jobs;

use App\Models\Auction;
use App\Models\BufferAccount;
use App\Models\Property;
use App\Models\PublicSetting;
use App\Services\BufferCaptionBuilder;
use App\Services\Lelang\AuctionSelector;
use App\Services\Lelang\LelangCaptionBuilder;
use App\Services\LokerGianyarBufferTest;
use App\Services\OtherProducts\OtherProductContentBuilder;
use App\Services\OtherProducts\OtherProductMediaResolver;
use App\Services\PropertyVideoBuilder;
use App\Services\SeratusArt\SeratusArtContentBuilder;
use App\Services\SeratusArt\SeratusProductRepository;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Build the bertahap "Tes — 1. Generate Video" reel out-of-band so FFmpeg
 * never runs inside the Livewire HTTP request. The PHP worker behind the
 * Filament page used to OOM mid-build and the reverse proxy returned 503;
 * pushing it to the queue removes that failure mode.
 *
 * The job picks a random Published property if the calling action didn't
 * already pin one, runs PropertyVideoBuilder, and writes the resulting S3
 * key + caption straight back onto the BufferAccount row so the page can
 * read them on the next refresh.
 */
class GenerateBufferTestVideo implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    /**
     * Persist a real timeout failure immediately. Without this, a worker that
     * reaches the 10-minute limit can reserve the database job again and the
     * UI only sees the less useful MaxAttemptsExceededException.
     */
    public bool $failOnTimeout = true;

    /**
     * @param  ?string  $productKind  When set (BufferAccount::PRODUCT_*), build
     *                                a "Produk Lain" promo reel instead of a
     *                                property / Seratus reel. null = default.
     */
    public function __construct(
        public int $bufferAccountId,
        public ?string $productKind = null,
        /**
         * The lot to test, when the operator picked one. Null falls back to
         * AuctionSelector, which is what the daily auto-post uses.
         */
        public ?int $auctionId = null,
        public ?string $lokerPreviewToken = null,
    ) {}

    /**
     * Called by the queue when retries are exhausted OR the job throws.
     * Without this, a job killed mid-FFmpeg by a worker restart (common
     * during deploys) leaves test_status stuck at 'generating' forever
     * because handle()'s catch block never ran — and the Filament page's
     * "Tes 1" button stays disabled, locking the user out. Mark the row
     * as failed so the UI is recoverable.
     */
    public function failed(?\Throwable $e = null): void
    {
        if ($this->productKind === BufferAccount::PRODUCT_LOKER_GIANYAR) {
            app(LokerGianyarBufferTest::class)->markGenerationFailed($this->bufferAccountId, $this->lokerPreviewToken ?? null, $e);

            return;
        }
        $account = BufferAccount::find($this->bufferAccountId);
        if (! $account || $account->test_product_kind === BufferAccount::PRODUCT_LOKER_GIANYAR) {
            return;
        }
        $message = $e?->getMessage() ?? 'Job exhausted retries (likely killed by a worker restart during FFmpeg).';
        $account->fill([
            'test_status' => BufferAccount::TEST_STATUS_FAILED,
            'test_error' => mb_substr($message, 0, 1000),
        ])->save();
    }

    public function handle(PropertyVideoBuilder $videoBuilder): void
    {
        if ($this->productKind === BufferAccount::PRODUCT_LOKER_GIANYAR) {
            app(LokerGianyarBufferTest::class)->renderPreview($this->bufferAccountId, $this->lokerPreviewToken ?? null, $videoBuilder);

            return;
        }
        $account = BufferAccount::find($this->bufferAccountId);
        if (! $account) {
            Log::warning('GenerateBufferTestVideo: account vanished', [
                'buffer_account_id' => $this->bufferAccountId,
            ]);

            return;
        }

        if ($account->promote_loker_gianyar) {
            if ($account->test_product_kind !== BufferAccount::PRODUCT_LOKER_GIANYAR) {
                $account->update([
                    'test_status' => BufferAccount::TEST_STATUS_IDLE,
                    'test_error' => null,
                ]);
            }

            return; // Ignore old/non-Loker jobs on an account now dedicated to Loker.
        }

        // "Produk Lain" promo reels (Jasa Pengukuran / Patok BPN) take priority
        // over the account's normal data source — the user explicitly asked for
        // this product when they clicked its Generate button.
        if ($this->productKind !== null) {
            $this->handleOtherProduct($account, $videoBuilder);

            return;
        }

        // Seratus Art accounts source from the product catalogue, not Property.
        if ($account->isSeratusArt()) {
            $this->handleSeratusArt($account, $videoBuilder);

            return;
        }

        // Property was pinned by the action when status was set to generating —
        // we still re-fetch in case the action dispatched without pinning
        // (e.g. retries or future call sites).
        $property = $account->test_property_id
            ? Property::find($account->test_property_id)
            : Property::query()
                ->where('status', 'Published')
                ->inRandomOrder()
                ->first();

        if (! $property) {
            $account->fill([
                'test_status' => BufferAccount::TEST_STATUS_FAILED,
                'test_error' => 'Tidak ada properti Published yang bisa dipakai.',
            ])->save();

            return;
        }

        try {
            $s3Key = $videoBuilder->build(
                $property,
                $account->whatsapp_number,
                $account->watermark_text,
                $account->audio_category,
                $account->hide_price || $property->hide_price,
            );
            $account->fill([
                'test_status' => BufferAccount::TEST_STATUS_READY,
                'test_property_id' => $property->id,
                'test_video_s3_key' => $s3Key,
                'test_image_url' => null,
                'test_caption' => $this->buildCaption($property, $account->whatsapp_number, $account->hide_price || $property->hide_price),
                'test_error' => null,
            ])->save();

            Log::info('GenerateBufferTestVideo: ready', [
                'buffer_account_id' => $account->id,
                'property_id' => $property->id,
                'video_s3_key' => $s3Key,
            ]);
        } catch (\Throwable $e) {
            $account->fill([
                'test_status' => BufferAccount::TEST_STATUS_FAILED,
                'test_error' => mb_substr($e->getMessage(), 0, 1000),
            ])->save();
            Log::warning('GenerateBufferTestVideo: failed', [
                'buffer_account_id' => $account->id,
                'property_id' => $property->id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    protected function buildCaption(Property $property, ?string $whatsappNumber = null, bool $hidePrice = false): string
    {
        return BufferCaptionBuilder::build($property, $whatsappNumber, $hidePrice);
    }

    /**
     * Test-video flow for a "Produk Lain" promo reel (issues #358 / #359):
     *
     *   - jasa_pengukuran → borrow 5 photos from a random Published Tanah /
     *     Kavlingan property and overlay the measurement-service copy.
     *   - patok_bpn       → use the bundled public/products/patok media.
     *   - sosmed_kos      → a random kos from the account's pasted JSON, using
     *     that kos's public image URLs and naming it in the overlay/caption.
     *   - jasa_drone      → up to two public videos plus five public images
     *     selected from JSON and composed into a 60-second branded reel.
     *   - master_cpns     → select one public image URL and store it unchanged
     *     for preview/posting; no video is generated.
     *
     * The shared test slot is stamped with test_product_kind so the matching
     * "Post ke Buffer" button knows what the ready video is.
     */
    protected function handleOtherProduct(BufferAccount $account, PropertyVideoBuilder $videoBuilder): void
    {
        $kind = $this->productKind;
        $label = OtherProductContentBuilder::label($kind);

        try {
            $propertyId = null;
            $testAuctionId = null;
            $caption = OtherProductContentBuilder::caption(
                $kind,
                $account->whatsapp_number,
            );

            if ($kind === BufferAccount::PRODUCT_MASTER_CPNS) {
                $imageUrl = app(OtherProductMediaResolver::class)
                    ->masterCpnsImage($account->master_cpns_json);
                if (! $imageUrl) {
                    $account->fill([
                        'test_status' => BufferAccount::TEST_STATUS_FAILED,
                        'test_error' => 'Gambar Master CPNS (JSON) kosong atau tidak valid — tidak ada URL gambar HTTP(S).',
                    ])->save();

                    return;
                }

                $account->fill([
                    'test_status' => BufferAccount::TEST_STATUS_READY,
                    'test_property_id' => null,
                    'test_product_kind' => $kind,
                    'test_video_s3_key' => null,
                    'test_image_url' => $imageUrl,
                    'test_caption' => $caption,
                    'test_error' => null,
                ])->save();

                Log::info('GenerateBufferTestVideo: ready (master CPNS image)', [
                    'buffer_account_id' => $account->id,
                    'image_url' => $imageUrl,
                ]);

                return;
            }

            if ($kind === BufferAccount::PRODUCT_LELANG) {
                $selector = app(AuctionSelector::class);

                // An operator-chosen lot wins over the normal rotation rules, but
                // never over the explicit social-posting switch. That switch is a
                // hard safety boundary, not a rotation preference.
                $auction = $this->auctionId !== null
                    ? Auction::find($this->auctionId)
                    : $selector->pick($account);

                if (! $auction || ! $auction->canBePostedToSocialMedia()) {
                    $account->fill([
                        'test_status' => BufferAccount::TEST_STATUS_FAILED,
                        // Counted per rule: the criteria span photos, the bidding
                        // deadline and the auction date, so naming only some of
                        // them sends people hunting through the wrong field.
                        'test_error' => $this->auctionId !== null
                            ? (! $auction
                                ? "Lot lelang #{$this->auctionId} tidak ditemukan."
                                : $auction->socialPostingBlockReason())
                            : $selector->reasonNoneEligible(),
                    ])->save();

                    return;
                }

                // Recorded so the Post button can write it to buffer_posts, which
                // is what stops the next auto-post from repeating this lot.
                $testAuctionId = $auction->id;
                $testAuctionFingerprint = $auction->social_review_fingerprint;

                // Unlike the fixed-template products, the copy comes from the
                // lot itself — so the generic caption computed above is
                // replaced rather than appended to.
                $caption = LelangCaptionBuilder::caption($auction, $account->whatsapp_number);

                $s3Key = $videoBuilder->buildFromSources(
                    array_values((array) ($auction->photos ?? [])),
                    [],
                    LelangCaptionBuilder::overlayLines($auction, $account->whatsapp_number),
                    $account->watermark_text,
                    'lelang-test-'.$auction->id,
                    $account->audio_category,
                );

                // The lot may be disabled, archived or repriced while FFmpeg
                // is running. Re-read the complete publishing boundary before
                // exposing the generated reel as ready to publish.
                $auction = Auction::find($auction->id);
                if (! $auction || ! $auction->canBePostedToSocialMedia()
                    || ! hash_equals((string) $auction->social_review_fingerprint, $testAuctionFingerprint)) {
                    $account->fill([
                        'test_status' => BufferAccount::TEST_STATUS_FAILED,
                        'test_auction_id' => $auction?->id,
                        'test_product_kind' => $kind,
                        'test_error' => $auction?->socialPostingBlockReason() ?? 'Lot lelang tidak ditemukan.',
                    ])->save();

                    return;
                }
            } elseif ($kind === BufferAccount::PRODUCT_JASA_PENGUKURAN) {
                $property = app(OtherProductMediaResolver::class)
                    ->jasaPengukuranProperty();
                if (! $property) {
                    $account->fill([
                        'test_status' => BufferAccount::TEST_STATUS_FAILED,
                        'test_error' => 'Tidak ada properti Published kategori Tanah/Kavlingan yang punya foto.',
                    ])->save();

                    return;
                }
                $propertyId = $property->id;
                $s3Key = $videoBuilder->buildForJasaPengukuran(
                    $property,
                    $account->whatsapp_number,
                    $account->watermark_text,
                    $account->audio_category,
                );
            } elseif ($kind === BufferAccount::PRODUCT_PATOK_BPN) {
                $s3Key = $videoBuilder->buildForPatok(
                    $account->whatsapp_number,
                    $account->watermark_text,
                    $account->audio_category,
                );
            } elseif ($kind === BufferAccount::PRODUCT_JASA_KONTRAKTOR) {
                $images = app(OtherProductMediaResolver::class)
                    ->jasaKontraktorImages(
                        PublicSetting::valueFor(PublicSetting::JASA_KONTRAKTOR_IMAGES),
                    );
                if ($images === []) {
                    $account->fill([
                        'test_status' => BufferAccount::TEST_STATUS_FAILED,
                        'test_error' => 'Public Settings Jasa Kontraktor harus berisi tepat 10 URL gambar publik yang unik.',
                    ])->save();

                    return;
                }
                $s3Key = $videoBuilder->buildForJasaKontraktor(
                    $images,
                    $account->whatsapp_number,
                    $account->watermark_text,
                    $account->audio_category,
                );
            } elseif ($kind === BufferAccount::PRODUCT_SOSMED_KOS) {
                $selection = app(OtherProductMediaResolver::class)
                    ->sosmedKosSelection($account->sosmed_kos_json);
                if (! $selection) {
                    $account->fill([
                        'test_status' => BufferAccount::TEST_STATUS_FAILED,
                        'test_error' => 'Data Foto Kos (JSON) kosong atau tidak valid — tidak ada kos berisi foto.',
                    ])->save();

                    return;
                }
                $s3Key = $videoBuilder->buildForSosmedKos(
                    $selection['images'],
                    $selection['name'],
                    $account->whatsapp_number,
                    $account->watermark_text,
                    $account->audio_category,
                );
                $caption = OtherProductContentBuilder::kosCaption(
                    $selection['name'],
                    $account->whatsapp_number,
                );
            } elseif ($kind === BufferAccount::PRODUCT_JASA_DRONE) {
                $media = app(OtherProductMediaResolver::class)
                    ->jasaDroneMediaSelection($account->jasa_drone_json);
                if ($media['videos'] === [] && $media['images'] === []) {
                    $account->fill([
                        'test_status' => BufferAccount::TEST_STATUS_FAILED,
                        'test_error' => 'Media Jasa Drone (JSON) kosong atau tidak valid — tidak ada URL video/foto HTTP(S).',
                    ])->save();

                    return;
                }
                $s3Key = $videoBuilder->buildForJasaDrone(
                    $media['videos'],
                    $account->whatsapp_number,
                    $account->watermark_text,
                    $account->audio_category,
                    $media['images'],
                );
            } else {
                $account->fill([
                    'test_status' => BufferAccount::TEST_STATUS_FAILED,
                    'test_error' => "Produk lain tidak dikenal: {$kind}",
                ])->save();

                return;
            }

            $account->fill([
                'test_status' => BufferAccount::TEST_STATUS_READY,
                'test_property_id' => $propertyId,
                // Always written, so a previous lelang test cannot leave its lot
                // attached to an unrelated product's slot.
                'test_auction_id' => $testAuctionId,
                'test_auction_review_fingerprint' => $testAuctionFingerprint ?? null,
                'test_product_kind' => $kind,
                'test_video_s3_key' => $s3Key,
                'test_image_url' => null,
                'test_caption' => $caption,
                'test_error' => null,
            ])->save();

            Log::info('GenerateBufferTestVideo: ready (other product)', [
                'buffer_account_id' => $account->id,
                'product_kind' => $kind,
                'property_id' => $propertyId,
                'video_s3_key' => $s3Key,
            ]);
        } catch (\Throwable $e) {
            $account->fill([
                'test_status' => BufferAccount::TEST_STATUS_FAILED,
                'test_error' => mb_substr($label.': '.$e->getMessage(), 0, 1000),
            ])->save();
            Log::warning('GenerateBufferTestVideo: failed (other product)', [
                'buffer_account_id' => $account->id,
                'product_kind' => $kind,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Test-video flow for a Seratus Art account: pick a random product from
     * the catalogue (cooldown is irrelevant for a manual test) and build the
     * reel + caption from it. No property is pinned (test_property_id stays
     * null), so the page's "test_property_display" is simply empty.
     */
    protected function handleSeratusArt(BufferAccount $account, PropertyVideoBuilder $videoBuilder): void
    {
        $product = app(SeratusProductRepository::class)->random();
        if (! $product) {
            $account->fill([
                'test_status' => BufferAccount::TEST_STATUS_FAILED,
                'test_error' => 'Tidak ada produk Seratus Art yang bisa dipakai.',
            ])->save();

            return;
        }

        try {
            $s3Key = $videoBuilder->buildForSeratusProduct(
                $product,
                $account->whatsapp_number,
                $account->watermark_text,
                $account->audio_category,
            );
            $account->fill([
                'test_status' => BufferAccount::TEST_STATUS_READY,
                'test_property_id' => null,
                'test_video_s3_key' => $s3Key,
                'test_image_url' => null,
                'test_caption' => SeratusArtContentBuilder::caption($product, $account->whatsapp_number),
                'test_error' => null,
            ])->save();

            Log::info('GenerateBufferTestVideo: ready (seratus)', [
                'buffer_account_id' => $account->id,
                'product_kode' => $product->id(),
                'video_s3_key' => $s3Key,
            ]);
        } catch (\Throwable $e) {
            $account->fill([
                'test_status' => BufferAccount::TEST_STATUS_FAILED,
                'test_error' => mb_substr($e->getMessage(), 0, 1000),
            ])->save();
            Log::warning('GenerateBufferTestVideo: failed (seratus)', [
                'buffer_account_id' => $account->id,
                'product_kode' => $product->id(),
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }
}
