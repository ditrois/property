<?php

namespace App\Services;

use App\Contracts\PublicMediaDefaults;
use App\Models\Audio;
use App\Models\BufferAccount;
use App\Models\Property;
use App\Services\OtherProducts\OtherProductContentBuilder;
use App\Services\OtherProducts\OtherProductMediaResolver;
use App\Services\OtherProducts\PatokOriginalMedia;
use App\Services\SeratusArt\SeratusArtContentBuilder;
use App\Services\SeratusArt\SeratusProduct;
use App\Support\MediaStorage;
use FFMpeg\FFProbe;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/**
 * Build a 30-second vertical property reel from photos + property fields, no
 * AI involved. Used by the Buffer posting pipeline.
 *
 * Pipeline:
 *   1. Pick up to 5 images from Property->photos / photo_denah, download from S3.
 *   2. Build a deterministic overlay PNG from property fields (title, price,
 *      location, sizes, room counts) drawn with PHP GD — no TTF dependency.
 *   3. One FFmpeg invocation: scale each photo to fit 720×1280 (padding the
 *      remainder black, never cropping), concat as a
 *      slideshow, overlay the PNG, loop the bundled background music
 *      underneath at full volume.
 *   4. Upload the resulting MP4 to S3 under `buffer/video/{id}_{ts}.mp4`.
 */
class PropertyVideoBuilder
{
    private const WIDTH = 720;

    private const HEIGHT = 1280;

    private const FPS = 24;

    private const IMAGE_SECONDS = 3;

    /**
     * Wall-clock budget for one render's FFmpeg work, in seconds.
     *
     * Every pass already had its own timeout, but nothing bounded their sum and
     * the segment loop runs once per photo — ten photos is ten 120s encodes
     * before the concat and overlay passes even start. Issue #1071 died with
     * MaxAttemptsExceededException at stage media_generation because a render
     * outran PostPropertyToBuffer's 600s timeout and the queue re-reserved the
     * job. Staying under that lets the render fail inside the job, with the
     * retry budget still intact.
     */
    public const RENDER_BUDGET_SECONDS = 420;

    /**
     * Remote source videos can be tens of megabytes. A 30-second request
     * timeout repeatedly truncated otherwise healthy downloads (issue #1598).
     * Keep one download attempt inside the queue job budget; the job itself
     * already owns the retry/backoff policy.
     */
    public const MEDIA_DOWNLOAD_TIMEOUT_SECONDS = 90;

    /** How many distinct photos to download — they may be looped beyond this. */
    private const MAX_PHOTOS = 5;

    /** How many distinct videos to download. */
    private const MAX_VIDEOS = 2;

    /** Cap on a single video clip; longer ones get trimmed. */
    private const MAX_VIDEO_SECONDS = 8;

    /** Target output duration. Media is looped to fill this exactly. */
    private const TARGET_SECONDS = 60;

    private const MIN_MEDIA = 1;

    /** Keep a 60-second 720p reel around 25 MB instead of 100+ MB. */
    private const VIDEO_BITRATE = '3000k';

    private const VIDEO_MAX_RATE = '4000k';

    private const VIDEO_BUFFER_SIZE = '8000k';

    /**
     * Overlay line shown in place of the price when the BufferAccount hides it
     * (hide_price / "Sembunyikan Harga"). Emoji-free plain text — the GD
     * overlay font can't render emoji — so this deliberately differs from the
     * caption's BufferCaptionBuilder::commentCta() wording (issue #407).
     */
    public const HIDDEN_PRICE_CTA = 'Komen "info" untuk detail lengkap & harga';

    /** Unix timestamp the current render must finish its FFmpeg work by. */
    private ?float $renderDeadline = null;

    public const LOKER_MEDIA_BUDGET_SECONDS = 240;

    private ?float $lokerDeadline = null;

    public function __construct(
        private string $ffmpegPath = '/usr/bin/ffmpeg',
        private string $ffprobePath = '/usr/bin/ffprobe',
        private ?string $photoDisk = null,
        private ?string $outputDisk = null,
    ) {
        $this->photoDisk ??= media_disk_name();
        $this->outputDisk ??= media_disk_name();
        $this->ffmpegPath = config('services.ffmpeg.ffmpeg_path', $this->ffmpegPath);
        $this->ffprobePath = config('services.ffmpeg.ffprobe_path', $this->ffprobePath);
    }

    /**
     * Build the video and return the S3 key of the uploaded MP4.
     *
     * @param  ?string  $whatsappNumber  Optional WhatsApp contact, rendered
     *                                   under the price in the centre block.
     * @param  ?string  $watermark  Optional small text rendered at the
     *                              very top and very bottom of the frame.
     * @param  bool  $hidePrice  When true the price line is dropped
     *                           from the overlay (BufferAccount->
     *                           hide_price, issue #407).
     *
     * @throws \RuntimeException when the property has no usable photos or
     *                           FFmpeg fails. Callers should catch and
     *                           surface a user-visible error.
     */
    public function build(
        Property $property,
        ?string $whatsappNumber = null,
        ?string $watermark = null,
        ?string $audioCategory = null,
        bool $hidePrice = false,
    ): string {
        return $this->buildFromSourcesWithOptions(
            $this->resolvePhotoPaths($property),
            $this->resolveVideoPaths($property),
            $this->buildOverlayLines($property, $whatsappNumber, $hidePrice),
            $watermark,
            (string) $property->id,
            $audioCategory,
            pinFirstPhoto: filled($property->primary_image),
        );
    }

    /**
     * Build a reel for a Seratus Art product instead of a Property. The
     * product's images are absolute Shopee CDN URLs (downloaded over HTTP),
     * the overlay is "<nama>" + "WA <nomor>", and there are no videos.
     */
    public function buildForSeratusProduct(
        SeratusProduct $product,
        ?string $whatsappNumber = null,
        ?string $watermark = null,
        ?string $audioCategory = null,
    ): string {
        return $this->buildFromSources(
            array_slice($product->gambar, 0, self::MAX_PHOTOS),
            [],
            SeratusArtContentBuilder::overlayLines($product, $whatsappNumber),
            $watermark,
            'seratus-'.(preg_replace('/[^A-Za-z0-9]+/', '', $product->id()) ?: 'x'),
            $audioCategory,
        );
    }

    /**
     * Build a "Jasa Pengukuran Ulang Tanah" reel. Borrows up to MAX_PHOTOS
     * photos from the given property (a Published kavlingan/tanah listing used
     * purely as a photo source) and overlays the fixed promo copy. The
     * property's own title/price are NOT rendered.
     */
    public function buildForJasaPengukuran(
        Property $property,
        ?string $whatsappNumber = null,
        ?string $watermark = null,
        ?string $audioCategory = null,
    ): string {
        return $this->buildFromSources(
            $this->resolvePhotoPaths($property),
            [],
            OtherProductContentBuilder::overlayLines(
                BufferAccount::PRODUCT_JASA_PENGUKURAN,
                $whatsappNumber,
            ),
            $watermark,
            'jasa-pengukuran-'.$property->id,
            $audioCategory,
        );
    }

    /**
     * Build a "Jual Patok Tanah BPN" reel from the original Patok photos and
     * video in the private release or the legacy bundled directory. The media
     * plan is reshuffled on every call, so the clip order changes each time.
     */
    public function buildForPatok(
        ?string $whatsappNumber = null,
        ?string $watermark = null,
        ?string $audioCategory = null,
    ): string {
        $media = app(OtherProductMediaResolver::class)->patokMedia();

        return $this->buildFromSources(
            $media['images'],
            $media['videos'],
            OtherProductContentBuilder::overlayLines(
                BufferAccount::PRODUCT_PATOK_BPN,
                $whatsappNumber,
            ),
            $watermark,
            'patok-bpn',
            $audioCategory,
        );
    }

    /**
     * Build a weekly contractor promo reel from the ten public image URLs
     * configured on the Buffer account. The resolver has already validated
     * and shuffled the complete list for this generation.
     *
     * @param  array<int, string>  $imageUrls
     */
    public function buildForJasaKontraktor(
        array $imageUrls,
        ?string $whatsappNumber = null,
        ?string $watermark = null,
        ?string $audioCategory = null,
    ): string {
        return $this->buildFromSources(
            array_values($imageUrls),
            [],
            OtherProductContentBuilder::overlayLines(
                BufferAccount::PRODUCT_JASA_KONTRAKTOR,
                $whatsappNumber,
            ),
            $watermark,
            'jasa-kontraktor-'.Str::lower(Str::random(6)),
            $audioCategory,
        );
    }

    /**
     * Build a "Sosmed Kos" reel from a single kos's public image URLs (already
     * picked + shuffled by OtherProductMediaResolver::sosmedKosSelection from
     * the operator-pasted JSON). The image URLs are absolute http(s) links
     * downloaded over HTTP — same path as Seratus Art product images — and the
     * overlay names the kos.
     *
     * @param  array<int, string>  $imageUrls  Public image URLs for one kos.
     */
    public function buildForSosmedKos(
        array $imageUrls,
        string $kosName,
        ?string $whatsappNumber = null,
        ?string $watermark = null,
        ?string $audioCategory = null,
    ): string {
        return $this->buildFromSources(
            array_values($imageUrls),
            [],
            OtherProductContentBuilder::kosOverlayLines(
                $kosName,
                $whatsappNumber,
            ),
            $watermark,
            'sosmed-kos-'.(preg_replace('/[^A-Za-z0-9]+/', '-', $kosName) ?: 'x'),
            $audioCategory,
        );
    }

    /**
     * Build a Jasa Drone reel from public portrait-video and still-image URLs.
     * The resolver caps each composition at two videos and five images before
     * the shared planner shuffles and cycles them into an exact 60-second reel.
     *
     * @param  array<int, string>  $videoUrls  Public HTTP(S) video URLs.
     */
    public function buildForJasaDrone(
        array $videoUrls,
        ?string $whatsappNumber = null,
        ?string $watermark = null,
        ?string $audioCategory = null,
        array $imageUrls = [],
    ): string {
        return $this->buildFromSources(
            array_values($imageUrls),
            array_values($videoUrls),
            OtherProductContentBuilder::overlayLines(
                BufferAccount::PRODUCT_JASA_DRONE,
                $whatsappNumber,
            ),
            $watermark,
            'jasa-drone-'.Str::lower(Str::random(6)),
            $audioCategory,
        );
    }

    /** All vacancy posters, in order, sharing one minute without text overlays. */
    public function buildForLokerGianyar(array $images, string $idPrefix, ?string $audioCategory = null): string
    {
        if ($images === [] || count($images) > 10) {
            throw new \InvalidArgumentException('Loker requires 1–10 images.');
        }
        // Downloads and every FFmpeg pass share a budget, leaving time for
        // Buffer metadata reads and the single publish attempt inside 600s.
        $this->lokerDeadline = $this->now() + self::LOKER_MEDIA_BUDGET_SECONDS;
        try {
            return $this->buildFromSourcesWithOptions($images, [], [], null, $idPrefix, $audioCategory, false, true);
        } finally {
            $this->lokerDeadline = null;
        }
    }

    /**
     * Core pipeline shared by property reels and Seratus Art product reels.
     *
     * @param  array<int, string>  $photoSources  S3 object keys OR absolute
     *                                            http(s) URLs (both resolved
     *                                            by downloadPhoto).
     * @param  array<int, string>  $videoSources  Same shape as $photoSources.
     * @param  array<int, string>  $overlayLines  Centre overlay block, in order.
     * @param  ?string  $watermark  Small top/bottom text.
     * @param  string  $idPrefix  Used in the output S3 key.
     * @param  ?string  $audioCategory  Restrict BGM to this Audio
     *                                  category (null = any active).
     *
     * @throws \RuntimeException when there is no usable media or FFmpeg fails.
     */
    public function buildFromSources(
        array $photoSources,
        array $videoSources,
        array $overlayLines,
        ?string $watermark,
        string $idPrefix,
        ?string $audioCategory = null,
    ): string {
        return $this->buildFromSourcesWithOptions(
            $photoSources,
            $videoSources,
            $overlayLines,
            $watermark,
            $idPrefix,
            $audioCategory,
            false,
        );
    }

    /**
     * Internal pipeline variant that can keep a selected property image as
     * the first segment without changing the public buildFromSources API used
     * by the other product generators and their test doubles.
     * Loker's ordered slideshow instead allocates one minute across all photos.
     *
     * @param  array<int, string>  $photoSources
     * @param  array<int, string>  $videoSources
     * @param  array<int, string>  $overlayLines
     */
    private function buildFromSourcesWithOptions(
        array $photoSources,
        array $videoSources,
        array $overlayLines,
        ?string $watermark,
        string $idPrefix,
        ?string $audioCategory,
        bool $pinFirstPhoto,
        bool $orderedSlideshow = false,
    ): string {
        if (count($photoSources) + count($videoSources) < self::MIN_MEDIA) {
            throw new \RuntimeException(
                "Source '{$idPrefix}' has no usable photos or videos — cannot build video.",
            );
        }

        $tempDir = sys_get_temp_dir().'/buffer_video_'.Str::random(8);
        mkdir($tempDir, 0755, true);

        try {
            Log::info('PropertyVideoBuilder: starting build', [
                'id' => $idPrefix,
                'photos' => count($photoSources),
                'videos' => count($videoSources),
            ]);

            $localPhotos = [];
            $allowPatokOriginals = $idPrefix === 'patok-bpn';
            $downloadDeadline = min($this->lokerDeadline ?? INF, microtime(true) + LokerImageDownloader::DOWNLOAD_BUDGET_SECONDS);
            $downloadedBytes = 0;
            foreach ($photoSources as $i => $source) {
                if ($orderedSlideshow) {
                    $path = sprintf('%s/photo_%02d.jpg', $tempDir, $i);
                    $downloadedBytes += app(LokerImageDownloader::class)->download($source, $path, $downloadDeadline,
                        LokerImageDownloader::MAX_TOTAL_BYTES - $downloadedBytes);
                    $localPhotos[] = $path;
                } else {
                    $localPhotos[] = $this->downloadPhoto($source, $tempDir, $i, $allowPatokOriginals);
                }
            }
            $localVideos = [];
            foreach ($videoSources as $i => $source) {
                $localVideos[] = $this->downloadVideo($source, $tempDir, $i, $allowPatokOriginals);
            }

            $videoDurations = [];
            foreach ($localVideos as $v) {
                $videoDurations[] = $this->getMediaDuration($v);
            }

            $overlayPng = $tempDir.'/overlay.png';
            $this->drawOverlay($overlayLines, $watermark, $overlayPng);

            $bgmPath = $this->resolveBgmPath($tempDir, $audioCategory);

            $plan = $orderedSlideshow
                ? $this->buildLokerGianyarMediaPlan($localPhotos)
                : $this->buildMediaPlan($localPhotos, $localVideos, $videoDurations, $pinFirstPhoto);
            Log::info('PropertyVideoBuilder: plan built', [
                'id' => $idPrefix,
                'segments' => count($plan),
                'total_seconds' => array_sum(array_column($plan, 'duration')),
            ]);

            $outputLocal = $tempDir.'/output.mp4';
            $this->runFfmpeg($plan, $overlayPng, $bgmPath, $outputLocal);

            $s3Key = sprintf(
                'buffer/video/%s_%s_%s.mp4',
                $idPrefix,
                now()->format('YmdHis'),
                Str::uuid()->toString(),
            );
            $this->uploadVideo($outputLocal, $s3Key);

            Log::info('PropertyVideoBuilder: uploaded', [
                'id' => $idPrefix,
                's3_key' => $s3Key,
            ]);

            return $s3Key;
        } finally {
            $this->cleanupTempDir($tempDir);
        }
    }

    /**
     * Compose the centre overlay block: title, price, and (optional)
     * WhatsApp contact. The watermark is rendered separately at the top
     * and bottom of the frame — it is NOT in this list.
     *
     * @param  bool  $hidePrice  When true the price line is omitted so the
     *                           reel never reveals the figure; a "comment info"
     *                           CTA (self::HIDDEN_PRICE_CTA) takes its place
     *                           (issue #407).
     * @return array<int, string>
     */
    public function buildOverlayLines(Property $property, ?string $whatsappNumber = null, bool $hidePrice = false): array
    {
        $lines = [];

        $title = trim($property->publicText($property->title));
        if ($title !== '') {
            $lines[] = $title;
        }

        if ($hidePrice || $property->hide_price) {
            // Price is suppressed: put the engagement CTA where the figure
            // would have been. Sibling to BufferCaptionBuilder::commentCta()
            // — the caption uses the emoji "Komentar" variant, but the GD
            // overlay font can't render emoji, so the video uses this plain
            // wording instead (issue #407).
            $lines[] = self::HIDDEN_PRICE_CTA;
        } else {
            $price = $this->priceLabel($property);
            if ($price !== '') {
                $lines[] = $price;
            }
        }

        $whatsapp = trim((string) ($whatsappNumber ?? ''));
        if ($whatsapp !== '') {
            $lines[] = 'WA '.$whatsapp;
        }

        return $lines;
    }

    private function priceLabel(Property $property): string
    {
        // One price policy for both surfaces: never turn an unspecified
        // rental/whole-lease amount into an annual video claim (#2066).
        return BufferCaptionBuilder::priceLabel($property);
    }

    private function locationLabel(Property $property): string
    {
        $location = $property->location;
        if (! $location) {
            return '';
        }
        // Walk up to 3 levels — enough for "Desa, Kecamatan, Kabupaten" — and
        // stop before hitting "Bali" / province root which adds noise.
        $parts = [];
        $current = $location;
        $guard = 0;
        while ($current && $guard++ < 3) {
            $name = trim((string) $current->name);
            if ($name !== '') {
                $parts[] = $name;
            }
            $current = $current->parent_id ? $current->parent()->first() : null;
        }

        return implode(', ', $parts);
    }

    private function specsLine(Property $property): string
    {
        $bits = [];
        if ($property->luas_tanah) {
            $bits[] = 'LT '.$property->luas_tanah.'m²';
        }
        if ($property->luas_bangunan) {
            $bits[] = 'LB '.$property->luas_bangunan.'m²';
        }
        if ($property->jumlah_kamar) {
            $bits[] = $property->jumlah_kamar.' KT';
        }
        if ($property->jumlah_kamar_mandi) {
            $bits[] = $property->jumlah_kamar_mandi.' KM';
        }

        return implode(' · ', $bits);
    }

    /**
     * Resolve up to MAX_PHOTOS image paths for a property reel. Listings with
     * no primary image retain the legacy photos-only order. Once a primary is
     * selected, photos and floor plans are combined, de-duplicated, and the
     * chosen image is moved to the front. A stale selection falls back to the
     * first available combined image.
     *
     * @return array<int, string>
     */
    protected function resolvePhotoPaths(Property $property): array
    {
        $photos = $this->collectStoragePaths((array) ($property->photos ?? []), PHP_INT_MAX);
        if (! filled($property->primary_image)) {
            if ($photos !== []) {
                return array_slice($photos, 0, self::MAX_PHOTOS);
            }

            return array_slice(
                $this->collectStoragePaths((array) ($property->photo_denah ?? []), PHP_INT_MAX),
                0,
                self::MAX_PHOTOS,
            );
        }

        $floorPlans = $this->collectStoragePaths((array) ($property->photo_denah ?? []), PHP_INT_MAX);
        $images = array_values(array_unique(array_merge($photos, $floorPlans)));
        $primary = $this->normaliseStoragePath($property->primary_image);

        if ($primary !== null && in_array($primary, $images, true)) {
            $images = array_values(array_filter($images, fn (string $image): bool => $image !== $primary));
            array_unshift($images, $primary);
        }

        return array_slice($images, 0, self::MAX_PHOTOS);
    }

    /**
     * Pull video S3 keys off Property->video (same shape as photos — a JSON
     * array of strings or arrays-with-'path').
     *
     * @return array<int, string>
     */
    private function resolveVideoPaths(Property $property): array
    {
        return $this->collectStoragePaths((array) ($property->video ?? []), self::MAX_VIDEOS);
    }

    /**
     * Shared normaliser for the photos / video JSON columns. Items may be
     * bare strings, arrays with 'path', or absolute URLs.
     *
     * @param  array<mixed>  $items
     * @return array<int, string>
     */
    private function collectStoragePaths(array $items, int $max): array
    {
        $paths = [];
        foreach ($items as $item) {
            $item = $this->normaliseStoragePath($item);
            if ($item === null) {
                continue;
            }
            $paths[] = $item;
            if (count($paths) >= $max) {
                break;
            }
        }

        return $paths;
    }

    private function normaliseStoragePath(mixed $item): ?string
    {
        if (is_array($item)) {
            $item = $item['path'] ?? $item[0] ?? null;
        }
        if (! is_string($item) || trim($item) === '') {
            return null;
        }
        if (Str::startsWith($item, ['http://', 'https://'])) {
            $item = MediaStorage::ownedKey($item) ?? (string) parse_url($item, PHP_URL_PATH);
        }

        return ltrim($item, '/');
    }

    private function downloadPhoto(string $source, string $tempDir, int $index, bool $allowPatokOriginals = false): string
    {
        $local = sprintf('%s/photo_%02d.jpg', $tempDir, $index);
        file_put_contents($local, $this->fetchMediaBytes($source, 'Photo', $allowPatokOriginals));

        return $local;
    }

    private function downloadVideo(string $source, string $tempDir, int $index, bool $allowPatokOriginals = false): string
    {
        $local = sprintf('%s/video_%02d.mp4', $tempDir, $index);
        file_put_contents($local, $this->fetchMediaBytes($source, 'Video', $allowPatokOriginals));

        return $local;
    }

    /**
     * Fetch the raw bytes for a media source. Absolute http(s) URLs (Seratus
     * Art product images on the Shopee CDN) are downloaded over HTTP; anything
     * else is treated as an object key on the configured photo disk (S3).
     */
    private function fetchMediaBytes(string $source, string $label, bool $allowPatokOriginals = false): string
    {
        if (str_starts_with($source, PatokOriginalMedia::PREFIX)) {
            if (! $allowPatokOriginals) {
                throw new \RuntimeException('Patok originals are only valid for a Patok media build.');
            }

            return app(PatokOriginalMedia::class)->bytes($source);
        }

        if (Str::startsWith($source, ['http://', 'https://'])) {
            $source = MediaStorage::ownedKey($source) ?? $source;
        }
        if (Str::startsWith($source, ['http://', 'https://'])) {
            $response = Http::connectTimeout(15)
                ->timeout(self::MEDIA_DOWNLOAD_TIMEOUT_SECONDS)
                ->get($source);
            if (! $response->successful()) {
                throw new \RuntimeException("{$label} download failed (HTTP {$response->status()}): {$source}");
            }

            return $response->body();
        }

        // Absolute local path (Patok BPN bundled media under public/products).
        // Only treated as local when it's an absolute path that exists — S3
        // object keys are relative ("buffer/video/…") so they fall through.
        if (Str::startsWith($source, DIRECTORY_SEPARATOR) && is_file($source)) {
            return (string) file_get_contents($source);
        }

        $disk = Storage::disk($this->photoDisk);
        if (! $disk->exists($source)) {
            throw new \RuntimeException("{$label} missing on disk: {$source}");
        }

        return $disk->get($source);
    }

    /**
     * FFprobe a local media file and return its duration in seconds.
     */
    public function getMediaDuration(string $localPath): float
    {
        $ffprobe = FFProbe::create(['ffprobe.binaries' => $this->ffprobePath]);

        return (float) $ffprobe->format($localPath)->get('duration');
    }

    /**
     * Build a media sequence that totals exactly TARGET_SECONDS by cycling
     * through the available photos and videos. Each photo contributes
     * IMAGE_SECONDS; each video contributes min(its real duration,
     * MAX_VIDEO_SECONDS). The final entry is trimmed so the sum lands on
     * the target.
     *
     * Order: photos and videos are shuffled together each call unless the
     * caller pins the first photo. Each video segment
     * also gets a random `startAt` offset inside its source clip — that way
     * a 30-second drone shot doesn't always show seconds 0–8.
     *
     * @param  array<int, string>  $photos  Local image paths
     * @param  array<int, string>  $videos  Local video paths
     * @param  array<int, float>  $durations  Probed video durations
     * @return array<int, array{type:string, path:string, duration:float, startAt?:float}>
     */
    public function buildMediaPlan(array $photos, array $videos, array $durations, bool $pinFirstPhoto = false): array
    {
        $pinnedPhoto = $pinFirstPhoto && $photos !== [] ? array_shift($photos) : null;
        $base = [];
        foreach ($videos as $i => $v) {
            $real = (float) ($durations[$i] ?? self::MAX_VIDEO_SECONDS);
            $duration = min(self::MAX_VIDEO_SECONDS, max(1.0, $real));
            // Random window inside the source clip — picks a start between 0
            // and (real - duration), so the trimmed segment lands anywhere
            // in the source instead of always at the beginning.
            $maxStart = max(0.0, $real - $duration);
            $startAt = $maxStart > 0 ? (mt_rand(0, (int) ($maxStart * 1000)) / 1000.0) : 0.0;
            $base[] = [
                'type' => 'video',
                'path' => $v,
                'duration' => $duration,
                'startAt' => $startAt,
            ];
        }
        foreach ($photos as $p) {
            $base[] = ['type' => 'image', 'path' => $p, 'duration' => (float) self::IMAGE_SECONDS];
        }
        if ($base !== []) {
            shuffle($base);
        }
        if ($pinnedPhoto !== null) {
            array_unshift($base, [
                'type' => 'image',
                'path' => $pinnedPhoto,
                'duration' => (float) self::IMAGE_SECONDS,
            ]);
        }
        if ($base === []) {
            return [];
        }

        $plan = [];
        $total = 0.0;
        $idx = 0;
        $safety = 0;
        while ($total < self::TARGET_SECONDS && $safety++ < 200) {
            $item = $base[$idx % count($base)];
            $remaining = self::TARGET_SECONDS - $total;
            $duration = (float) min($item['duration'], $remaining);
            if ($duration < 0.1) {
                break; // would be a noise-thin segment
            }
            $segment = [
                'type' => $item['type'],
                'path' => $item['path'],
                'duration' => $duration,
            ];
            if (isset($item['startAt'])) {
                $segment['startAt'] = $item['startAt'];
            }
            $plan[] = $segment;
            $total += $duration;
            $idx++;
        }

        return $plan;
    }

    /**
     * Allocate exact frames, not rounded seconds: all photos appear once, in
     * order, with equal time (+/- one frame). One photo occupies all 60 seconds.
     *
     * @return array<int, array{type: string, path: string, duration: float, frames: int}>
     */
    public function buildLokerGianyarMediaPlan(array $photos): array
    {
        if ($photos === []) {
            throw new \InvalidArgumentException('Loker Gianyar requires at least one image.');
        }
        $frames = self::TARGET_SECONDS * self::FPS;
        if (count($photos) > $frames) {
            throw new \InvalidArgumentException('Too many images for a one-minute slideshow.');
        }
        $each = intdiv($frames, count($photos));
        $extra = $frames % count($photos);

        return array_map(function (string $path, int $index) use ($each, $extra): array {
            $count = $each + ($index < $extra ? 1 : 0);

            return ['type' => 'image', 'path' => $path, 'duration' => $count / self::FPS, 'frames' => $count];
        }, array_values($photos), array_keys(array_values($photos)));
    }

    /**
     * Draw the overlay PNG: white text with black outline.
     *
     * Layout:
     *   - optional small watermark line at top
     *   - centre block: title / price / WhatsApp (one shared size)
     *   - optional small watermark line at bottom
     *
     * @param  array<int, string>  $lines  centre block, in order
     * @param  ?string  $watermark  small text top + bottom
     */
    private function drawOverlay(array $lines, ?string $watermark, string $outputPath): void
    {
        $w = self::WIDTH;
        $h = self::HEIGHT;

        $img = imagecreatetruecolor($w, $h);
        imagesavealpha($img, true);
        imagealphablending($img, false);
        $transparent = imagecolorallocatealpha($img, 0, 0, 0, 127);
        imagefill($img, 0, 0, $transparent);
        imagealphablending($img, true);

        $white = imagecolorallocate($img, 255, 255, 255);
        $black = imagecolorallocate($img, 0, 0, 0);

        // Arimo Bold for everything — Helvetica-metric-compatible sans-serif
        // (same glyph widths as Helvetica, Apache licensed). Title and price
        // share one font + one size so the block reads as a single unit.
        $font = resource_path('fonts/Arimo-Bold.ttf');

        // Probe with imagettfbbox before trusting it. file_exists alone isn't
        // enough — prod has shown "Could not read font" even when the file is
        // on disk (FreeType build issues, path/permission weirdness). If the
        // probe fails, fall back to bitmap with a log so we know exactly
        // which path was attempted.
        $hasTtf = function_exists('imagettftext') && $this->probeFont($font);

        if (! $hasTtf) {
            Log::warning('PropertyVideoBuilder: TTF font unusable, falling back to bitmap', [
                'font' => $font,
                'font_exists' => file_exists($font),
                'has_imagettftext' => function_exists('imagettftext'),
            ]);
            $this->drawOverlayBitmap($img, $lines, $w, $h, $white, $black);
            imagepng($img, $outputPath);
            unset($img);

            return;
        }

        $cleaned = array_values(array_filter(array_map(
            fn ($l) => trim((string) $l),
            $lines,
        ), fn ($l) => $l !== ''));

        // All lines share the same Arimo Bold at one size so title + price
        // read as one unified block (per user request).
        $size = 30;
        $sizes = [];
        $fonts = [];
        foreach ($cleaned as $i => $text) {
            $sizes[$i] = $size;
            $fonts[$i] = $font;
        }

        $padX = 48;
        $maxWidthPx = $w - ($padX * 2);

        try {
            // Flag the LAST wrap-line of each section (title, price, WA) so
            // we can render a bigger gap after it than between wrap-lines of
            // the same section. Without this, a multi-line title and the
            // price below it look like one continuous wall of text.
            $wrapped = [];
            foreach ($cleaned as $i => $text) {
                $parts = $this->wrapTtfText($text, $fonts[$i], $sizes[$i], $maxWidthPx);
                $lastIdx = count($parts) - 1;
                foreach ($parts as $j => $part) {
                    $wrapped[] = [
                        'text' => $part,
                        'size' => $sizes[$i],
                        'font' => $fonts[$i],
                        'endsSection' => $j === $lastIdx,
                    ];
                }
            }

            // Centre block. Skipped entirely if there are no lines (e.g.
            // property with no title and no price) so we don't measure a
            // zero-entry array.
            if (! empty($wrapped)) {
                $wrapSpacing = 14;     // between wrap lines inside one section
                $sectionSpacing = 60;  // between distinct sections (title → price → WA)
                $heights = [];
                foreach ($wrapped as $entry) {
                    $box = imagettfbbox($entry['size'], 0, $entry['font'], $entry['text']);
                    $heights[] = abs($box[1] - $box[7]);
                }

                $lastIdx = count($wrapped) - 1;
                $totalHeight = array_sum($heights);
                for ($i = 0; $i < $lastIdx; $i++) {
                    $totalHeight += $wrapped[$i]['endsSection'] ? $sectionSpacing : $wrapSpacing;
                }
                // Random vertical position so the same property doesn't always
                // post with the block dead-centre. Stays clear of the top and
                // bottom watermarks (each at 80 px from the frame edge plus
                // ~40 px tall) — the safe zone is ~160 px from each edge.
                $safeTop = 160;
                $safeBottom = $h - 160 - $totalHeight;
                if ($safeBottom < $safeTop) {
                    // Text block is too tall to fit with the watermark gutter;
                    // fall back to dead-centre.
                    $startY = (int) (($h - $totalHeight) / 2);
                } else {
                    $startY = random_int($safeTop, $safeBottom);
                }

                $y = $startY;
                foreach ($wrapped as $i => $entry) {
                    $box = imagettfbbox($entry['size'], 0, $entry['font'], $entry['text']);
                    $textW = abs($box[2] - $box[0]);
                    $x = max($padX, (int) (($w - $textW) / 2));
                    $baseline = $y + $heights[$i]; // GD's y is the baseline

                    // Outline first (8-way black stroke), then white fill on top.
                    foreach ([[-3, -3], [0, -3], [3, -3], [-3, 0], [3, 0], [-3, 3], [0, 3], [3, 3]] as $off) {
                        imagettftext($img, $entry['size'], 0, $x + $off[0], $baseline + $off[1], $black, $entry['font'], $entry['text']);
                    }
                    imagettftext($img, $entry['size'], 0, $x, $baseline, $white, $entry['font'], $entry['text']);

                    $y += $heights[$i];
                    if ($i < $lastIdx) {
                        $y += $entry['endsSection'] ? $sectionSpacing : $wrapSpacing;
                    }
                }
            }

            // Top + bottom watermark — smaller font, padded inward from the
            // frame edge. Skipped silently if the operator didn't set one.
            $watermark = trim((string) ($watermark ?? ''));
            if ($watermark !== '') {
                $wmSize = 16;
                $wmPadY = 80;
                $wmBox = imagettfbbox($wmSize, 0, $font, $watermark);
                $wmW = abs($wmBox[2] - $wmBox[0]);
                $wmH = abs($wmBox[1] - $wmBox[7]);
                $wmX = max($padX, (int) (($w - $wmW) / 2));

                foreach ([$wmPadY + $wmH, $h - $wmPadY] as $wmBaseline) {
                    foreach ([[-2, -2], [0, -2], [2, -2], [-2, 0], [2, 0], [-2, 2], [0, 2], [2, 2]] as $off) {
                        imagettftext($img, $wmSize, 0, $wmX + $off[0], $wmBaseline + $off[1], $black, $font, $watermark);
                    }
                    imagettftext($img, $wmSize, 0, $wmX, $wmBaseline, $white, $font, $watermark);
                }
            }
        } catch (\Throwable $e) {
            // Last-ditch defence: if TTF rendering errored mid-stream
            // (corrupted glyph, surprise FreeType quirk), wipe the partial
            // canvas and re-draw with bitmap so we still ship *some* overlay
            // instead of failing the whole video build.
            Log::warning('PropertyVideoBuilder: TTF render threw, falling back to bitmap', [
                'error' => $e->getMessage(),
            ]);
            $transparentReset = imagecolorallocatealpha($img, 0, 0, 0, 127);
            imagealphablending($img, false);
            imagefilledrectangle($img, 0, 0, $w, $h, $transparentReset);
            imagealphablending($img, true);
            $this->drawOverlayBitmap($img, $cleaned, $w, $h, $white, $black);
        }

        imagesavealpha($img, true);
        imagepng($img, $outputPath);
        unset($img);
    }

    /**
     * Returns true only if FreeType can actually open and measure the TTF
     * at the given path. file_exists() alone isn't enough — production has
     * shown "Could not read font" even with the file on disk, so we probe
     * the actual API with @ + try/catch before trusting it.
     */
    private function probeFont(string $path): bool
    {
        if (! file_exists($path)) {
            return false;
        }
        try {
            $box = @imagettfbbox(20, 0, $path, 'probe');

            return is_array($box) && count($box) === 8;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Bitmap-font fallback for environments without FreeType (or when TTF
     * probing failed). Same output shape as the TTF path — transparent PNG,
     * centered text, 8-way outline.
     *
     * @param  array<int, string>  $lines
     */
    private function drawOverlayBitmap(\GdImage $img, array $lines, int $w, int $h, int $white, int $black): void
    {
        $font = 5;
        $charW = imagefontwidth($font);
        $charH = imagefontheight($font);
        $lineSpacing = 8;
        $lineH = $charH + $lineSpacing;
        $padX = 36;
        $maxChars = (int) floor(($w - $padX * 2) / ($charW * 3));

        $wrapped = [];
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }
            if (mb_strlen($line) <= $maxChars) {
                $wrapped[] = $line;

                continue;
            }
            $current = '';
            foreach (explode(' ', $line) as $word) {
                if ($current === '') {
                    $current = $word;
                } elseif (mb_strlen($current.' '.$word) <= $maxChars) {
                    $current .= ' '.$word;
                } else {
                    $wrapped[] = $current;
                    $current = $word;
                }
            }
            if ($current !== '') {
                $wrapped[] = $current;
            }
        }

        if (empty($wrapped)) {
            return;
        }

        $totalHeight = count($wrapped) * $lineH * 3 - $lineSpacing * 3;
        $startY = (int) (($h - $totalHeight) / 2);

        // Draw to a small image then scale up 3x.
        $smallW = (int) ($w / 3);
        $smallH = (int) ($h / 3);
        $small = imagecreatetruecolor($smallW, $smallH);
        imagesavealpha($small, true);
        imagealphablending($small, false);
        $smallTransparent = imagecolorallocatealpha($small, 0, 0, 0, 127);
        imagefill($small, 0, 0, $smallTransparent);
        imagealphablending($small, true);
        $smallWhite = imagecolorallocate($small, 255, 255, 255);
        $smallBlack = imagecolorallocate($small, 0, 0, 0);

        foreach ($wrapped as $i => $text) {
            $textW = strlen($text) * $charW;
            $x = max(12, (int) (($smallW - $textW) / 2));
            $y = (int) (($startY + ($i * $lineH * 3)) / 3);
            foreach ([[-1, -1], [0, -1], [1, -1], [-1, 0], [1, 0], [-1, 1], [0, 1], [1, 1]] as $off) {
                imagestring($small, $font, $x + $off[0], $y + $off[1], $text, $smallBlack);
            }
            imagestring($small, $font, $x, $y, $text, $smallWhite);
        }

        imagecopyresampled($img, $small, 0, 0, 0, 0, $w, $h, $smallW, $smallH);
        unset($small);
    }

    /**
     * Word-wrap TTF text so each line fits within $maxWidthPx.
     *
     * @return array<int, string>
     */
    private function wrapTtfText(string $text, string $fontPath, int $size, int $maxWidthPx): array
    {
        $words = preg_split('/\s+/', trim($text)) ?: [];
        if (empty($words)) {
            return [];
        }
        $lines = [];
        $current = '';
        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;
            $box = imagettfbbox($size, 0, $fontPath, $candidate);
            $w = abs($box[2] - $box[0]);
            if ($w <= $maxWidthPx || $current === '') {
                $current = $candidate;
            } else {
                $lines[] = $current;
                $current = $word;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }

    /**
     * Single FFmpeg invocation: build slideshow + overlay PNG + looped BGM.
     * Two-pass encoding to minimise FFmpeg peak memory.
     *
     * Pass 1 (per segment): encode one short MP4 per plan entry — at most one
     * input open at a time, so RAM scales O(1) regardless of plan length.
     * Pass 2 (concat-copy):  glue the silent segments together with
     * `-c copy` (no re-decode, no re-encode).
     * Pass 3 (overlay+BGM): single short final pass that applies the text
     * overlay PNG and mixes in looped background music.
     *
     * The old single-pass implementation kept ~20 inputs open simultaneously
     * for the 60s/looped plan, which OOM-killed the queue worker on prod.
     *
     * @param  array{type:string, path:string, duration:float}  $segment
     * @return array<int, string>
     */
    public function buildSegmentCommand(array $segment, string $outputPath): array
    {
        $w = self::WIDTH;
        $h = self::HEIGHT;
        $cmd = [$this->ffmpegPath];

        if ($segment['type'] === 'image') {
            $cmd[] = '-loop';
            $cmd[] = '1';
            if (! isset($segment['frames'])) {
                $cmd[] = '-t';
                $cmd[] = (string) $segment['duration'];
            }
            $cmd[] = '-i';
            $cmd[] = $segment['path'];
            $outputOpts = isset($segment['frames']) ? ['-frames:v', (string) $segment['frames']] : [];
        } else {
            // -ss AFTER -i is the "output-side seek" form: FFmpeg decodes
            // from t=0 and discards frames until the requested time, then
            // re-bases the output PTS to 0. Input-side seek (-ss before -i)
            // is faster but it keeps the source clip's original timestamps,
            // which gives concat-copy a Frankenstein timeline — the final
            // overlay+audio pass then maps the static overlay PNG using the
            // first segment's timing, so the text only shows for the first
            // segment's duration. Output-side seek costs a few hundred ms
            // per clip for a 30s source — worth it for correct timing.
            $cmd[] = '-i';
            $cmd[] = $segment['path'];
            $outputOpts = [
                '-ss', (string) ($segment['startAt'] ?? 0),
                '-t', (string) $segment['duration'],
            ];
        }

        // Scale to FIT (decrease) and pad the leftover space with black. Never
        // crop: a listing photo that has been cut to fill a 9:16 frame can lose
        // the very thing it was taken to show — the roof, the frontage, a whole
        // wing of the building. Black bars are the cheaper mistake.
        //
        // Applies to videos as well as images; both segment types share this
        // filter chain.
        $vf = sprintf(
            'scale=%d:%d:force_original_aspect_ratio=decrease,pad=%d:%d:(ow-iw)/2:(oh-ih)/2:black,setsar=1,fps=%d',
            $w, $h, $w, $h, self::FPS,
        );

        return array_merge($cmd, $outputOpts, [
            '-vf', $vf,
            '-c:v', 'libx264',
            '-preset', 'ultrafast',
            '-b:v', self::VIDEO_BITRATE,
            '-maxrate', self::VIDEO_MAX_RATE,
            '-bufsize', self::VIDEO_BUFFER_SIZE,
            '-pix_fmt', 'yuv420p',
            '-r', (string) self::FPS,
            '-an', // strip audio; we'll add BGM in the final pass
            '-threads', '1',
            '-y',
            $outputPath,
        ]);
    }

    /**
     * Pass 2: stream-copy concat over a listfile of silent segments. No
     * re-encode, so this is essentially free in CPU/memory terms.
     *
     * @return array<int, string>
     */
    public function buildConcatCommand(string $listFile, string $outputPath): array
    {
        return [
            $this->ffmpegPath,
            '-f', 'concat',
            '-safe', '0',
            '-i', $listFile,
            '-c', 'copy',
            '-y',
            $outputPath,
        ];
    }

    /**
     * Pass 3: overlay the title/price PNG on top of the concatenated silent
     * video, then layer in looped BGM. Only three inputs open at once.
     *
     * @return array<int, string>
     */
    public function buildOverlayAndAudioCommand(
        string $silentVideo,
        string $overlayPng,
        string $bgmPath,
        float $duration,
        string $outputPath,
    ): array {
        return [
            $this->ffmpegPath,
            '-i', $silentVideo,
            // -loop 1 + -framerate makes the overlay PNG produce a continuous
            // stream of frames instead of a single PTS-0 frame. Without it
            // the overlay filter's eof_action=repeat doesn't reliably keep
            // the PNG visible across the whole 60-second main video — text
            // ended up only showing on the first segment of the concatenated
            // silent reel. Looping the PNG is the documented cookbook fix.
            '-loop', '1',
            '-framerate', (string) self::FPS,
            '-i', $overlayPng,
            '-stream_loop', '-1',
            '-i', $bgmPath,
            '-filter_complex', '[0:v][1:v]overlay=0:0[outv]',
            '-map', '[outv]',
            '-map', '2:a',
            '-c:v', 'libx264',
            '-preset', 'ultrafast',
            '-b:v', self::VIDEO_BITRATE,
            '-maxrate', self::VIDEO_MAX_RATE,
            '-bufsize', self::VIDEO_BUFFER_SIZE,
            '-pix_fmt', 'yuv420p',
            '-r', (string) self::FPS,
            '-c:a', 'aac',
            '-b:a', '128k',
            '-t', (string) $duration,
            '-shortest',
            '-threads', '1',
            '-movflags', '+faststart',
            '-y',
            $outputPath,
        ];
    }

    /**
     * Pick the background music for this build.
     *
     * Strategy: if the Audio library has any active rows, pick one at random
     * and download it to $tempDir for FFmpeg to read locally. Validate the
     * file with FFprobe before returning — prod has surfaced uploaded mp3s
     * that FFmpeg can't parse ("Failed to find two consecutive MPEG audio
     * frames"), which previously crashed the final pass after wasting 90s
     * on segment encoding. Otherwise fall back to the bundled MP3 in
     * public/.
     *
     * @param  ?string  $audioCategory  Restrict the pool to this Audio category
     *                                  (Lagu Bali / Lagu Indo / Lagu Luar).
     *                                  Null means "All Categories" — any active
     *                                  track is eligible.
     */
    public function resolveBgmPath(string $tempDir, ?string $audioCategory = null): string
    {
        $audio = Audio::query()
            ->where('is_active', true)
            ->when(
                $audioCategory !== null && $audioCategory !== '',
                fn ($q) => $q->where('category', $audioCategory),
            )
            ->inRandomOrder()
            ->first();
        if ($audio && $audio->file_path) {
            $disk = Storage::disk($this->photoDisk);
            if ($disk->exists($audio->file_path)) {
                $localBgm = $tempDir.'/bgm_'.basename($audio->file_path);
                file_put_contents($localBgm, $disk->get($audio->file_path));
                if ($this->isPlayableAudio($localBgm)) {
                    return $localBgm;
                }
                Log::warning('PropertyVideoBuilder: Audio file unplayable, falling back to bundled', [
                    'audio_id' => $audio->id,
                    'file_path' => $audio->file_path,
                ]);
                @unlink($localBgm);
            }
        }

        $bundled = app(PublicMediaDefaults::class)->backgroundMusicPath();
        if (! is_string($bundled) || ! is_file($bundled)) {
            throw new \RuntimeException(
                'No active Audio rows and no configured fallback music file.',
            );
        }

        return $bundled;
    }

    /**
     * Probe an audio file with FFprobe; returns true only if it can be opened
     * AND reports a non-trivial duration. Used by resolveBgmPath() to detect
     * corrupt uploads (truncated, wrong container, non-audio bytes) BEFORE
     * the final FFmpeg pass blows up on them.
     */
    protected function isPlayableAudio(string $path): bool
    {
        try {
            $ffprobe = FFProbe::create(['ffprobe.binaries' => $this->ffprobePath]);
            $duration = (float) $ffprobe->format($path)->get('duration');

            return $duration > 0.5;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Orchestrate the three FFmpeg passes. Logs progress between passes so
     * any worker death tells us exactly which step it died on.
     *
     * @param  array<int, array{type:string, path:string, duration:float}>  $plan
     */
    protected function runFfmpeg(array $plan, string $overlayPng, string $bgmPath, string $outputPath): void
    {
        $tempDir = dirname($outputPath);
        $totalDuration = array_sum(array_column($plan, 'duration'));

        $this->beginRenderBudget();

        try {
            $this->runFfmpegPasses($plan, $tempDir, $overlayPng, $bgmPath, $totalDuration, $outputPath);
        } finally {
            $this->endRenderBudget();
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $plan
     */
    private function runFfmpegPasses(
        array $plan,
        string $tempDir,
        string $overlayPng,
        string $bgmPath,
        float $totalDuration,
        string $outputPath,
    ): void {
        // Pass 1: encode each segment in isolation. One input open at a time.
        $segmentPaths = [];
        $encodedSegments = [];
        foreach ($plan as $i => $segment) {
            // The 60-second planner cycles a smaller source set. Reusing an
            // already-encoded segment avoids encoding the same 2-video +
            // 5-image Jasa Drone media twice just to repeat it in the concat.
            $cacheKey = implode('|', [
                $segment['type'],
                $segment['path'],
                number_format((float) $segment['duration'], 3, '.', ''),
                number_format((float) ($segment['startAt'] ?? 0), 3, '.', ''),
            ]);
            if (isset($encodedSegments[$cacheKey])) {
                $segmentPaths[] = $encodedSegments[$cacheKey];
                Log::info('PropertyVideoBuilder: segment reused', [
                    'index' => $i,
                    'type' => $segment['type'],
                    'duration' => $segment['duration'],
                ]);

                continue;
            }

            $segPath = sprintf('%s/seg_%03d.mp4', $tempDir, $i);
            $this->runProcess($this->buildSegmentCommand($segment, $segPath), 120);
            $segmentPaths[] = $segPath;
            $encodedSegments[$cacheKey] = $segPath;
            Log::info('PropertyVideoBuilder: segment encoded', [
                'index' => $i,
                'type' => $segment['type'],
                'duration' => $segment['duration'],
                'bytes' => @filesize($segPath) ?: 0,
            ]);
        }

        // Pass 2: stream-copy concat — free in CPU/memory terms.
        $listFile = $tempDir.'/concat_list.txt';
        $listLines = array_map(
            fn ($s) => "file '".str_replace("'", "'\\''", $s)."'",
            $segmentPaths,
        );
        file_put_contents($listFile, implode("\n", $listLines));

        $silentVideo = $tempDir.'/silent.mp4';
        $this->runProcess($this->buildConcatCommand($listFile, $silentVideo), 60);
        Log::info('PropertyVideoBuilder: segments concatenated', [
            'bytes' => @filesize($silentVideo) ?: 0,
        ]);

        // Pass 3: overlay text + BGM audio.
        $this->runProcess(
            $this->buildOverlayAndAudioCommand($silentVideo, $overlayPng, $bgmPath, $totalDuration, $outputPath),
            300,
        );
        Log::info('PropertyVideoBuilder: final pass complete', [
            'bytes' => @filesize($outputPath) ?: 0,
        ]);
    }

    /** Start the wall-clock budget for one render. */
    protected function beginRenderBudget(): void
    {
        $this->renderDeadline = min($this->now() + self::RENDER_BUDGET_SECONDS, $this->lokerDeadline ?? INF);
    }

    protected function endRenderBudget(): void
    {
        $this->renderDeadline = null;
    }

    /** Seam for tests; production reads the real clock. */
    protected function now(): float
    {
        return microtime(true);
    }

    /**
     * Clamp one pass to the budget the whole render has left.
     *
     * @throws \RuntimeException once the budget is gone
     */
    private function boundedTimeout(int $timeout): int
    {
        if ($this->renderDeadline === null) {
            return $timeout;
        }

        $remaining = (int) ceil($this->renderDeadline - $this->now());

        if ($remaining <= 0) {
            throw new \RuntimeException(sprintf(
                'FFmpeg render budget of %ds exhausted before this pass could start.',
                self::RENDER_BUDGET_SECONDS,
            ));
        }

        return min($timeout, $remaining);
    }

    /**
     * @param  array<int, string>  $cmd
     */
    protected function runProcess(array $cmd, int $timeout): void
    {
        $this->executeProcess($cmd, $this->boundedTimeout($timeout));
    }

    /**
     * @param  array<int, string>  $cmd
     */
    protected function executeProcess(array $cmd, int $timeout): void
    {
        $process = new Process($cmd);
        $process->setTimeout($timeout);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new \RuntimeException(
                'FFmpeg failed (exit '.$process->getExitCode().'): '
                .mb_substr($process->getErrorOutput(), -500),
            );
        }
    }

    /**
     * Upload an encoded reel without copying the entire MP4 into PHP memory.
     * A Jasa Drone reel used to exceed 100 MB, and file_get_contents() here
     * could OOM-kill the queue worker before Laravel had a chance to record
     * the real exception.
     */
    protected function uploadVideo(string $localPath, string $s3Key): void
    {
        $stream = fopen($localPath, 'rb');
        if ($stream === false) {
            throw new \RuntimeException("Unable to open encoded video for upload: {$localPath}");
        }

        $inventory = app(BufferGeneratedVideoInventory::class);
        $intent = null;
        try {
            $intent = $inventory->reserve($this->outputDisk, $s3Key, $localPath);
            $uploaded = Storage::disk($this->outputDisk)->put(
                $s3Key,
                $stream,
                ['visibility' => 'public'],
            );
            if (! $uploaded) {
                throw new \RuntimeException("Video upload failed: {$s3Key}");
            }
            $inventory->ready($intent);
        } catch (\Throwable $e) {
            if ($intent !== null) {
                $inventory->failed($intent);
            }
            throw $e;
        } finally {
            // Some filesystem adapters consume and close the stream themselves.
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

    }

    private function cleanupTempDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $file) {
            $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }
        @rmdir($dir);
    }
}
