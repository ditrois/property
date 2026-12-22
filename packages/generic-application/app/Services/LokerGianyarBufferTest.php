<?php

namespace App\Services;

use App\Jobs\GenerateBufferTestVideo;
use App\Models\BufferAccount;
use App\Models\BufferPost;
use App\Models\LokerGianyarListing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class LokerGianyarBufferTest
{
    public function queuePreview(int $accountId, int $listingId): void
    {
        $token = DB::transaction(function () use ($accountId, $listingId) {
            $account = BufferAccount::query()->lockForUpdate()->findOrFail($accountId);
            if (! $account->promote_loker_gianyar) {
                throw new RuntimeException('Mode Loker Gianyar sudah tidak dipilih.');
            }
            if ($account->test_status === BufferAccount::TEST_STATUS_GENERATING && $account->test_started_at?->gt(now()->subMinutes(10))) {
                throw new RuntimeException('Video sedang dibuat. Tunggu, atau reset tes.');
            }
            if ($account->test_status === BufferAccount::TEST_STATUS_LOKER_SUBMITTED) {
                throw new RuntimeException('Periksa hasil pengiriman sebelumnya di Buffer sebelum mereset tes.');
            }
            $listing = LokerGianyarListing::query()->postable()->mediaAvailable()->find($listingId);
            if (! $listing) {
                throw new RuntimeException('Lowongan sudah tidak tersedia untuk tes.');
            }

            $token = Str::random(32);
            $account->fill([
                'test_status' => BufferAccount::TEST_STATUS_GENERATING,
                'test_product_kind' => BufferAccount::PRODUCT_LOKER_GIANYAR,
                'test_property_id' => null,
                'test_auction_id' => null,
                'test_auction_review_fingerprint' => null,
                'test_video_s3_key' => null,
                'test_image_url' => null,
                'test_caption' => null,
                'test_error' => null,
                'test_started_at' => now(),
                'test_loker_preview' => [
                    'token' => $token,
                    'listing_id' => $listing->id,
                    'fingerprint' => $listing->contentFingerprint(),
                    'channels' => $account->getSelectedChannelIds(),
                ],
            ])->save();

            return $token;
        });

        GenerateBufferTestVideo::dispatch($accountId, BufferAccount::PRODUCT_LOKER_GIANYAR, lokerPreviewToken: $token);
    }

    public function renderPreview(int $accountId, ?string $token, PropertyVideoBuilder $builder): void
    {
        $account = BufferAccount::find($accountId);
        if (! $this->matches($account, $token, BufferAccount::TEST_STATUS_GENERATING)) {
            return;
        }

        try {
            $listing = $this->currentListing($account);
            $key = $builder->buildForLokerGianyar($listing->images, "loker-test-{$listing->id}-{$token}", $account->audio_category);
            DB::transaction(function () use ($accountId, $token, $key) {
                $account = BufferAccount::query()->lockForUpdate()->find($accountId);
                if (! $this->matches($account, $token, BufferAccount::TEST_STATUS_GENERATING)) {
                    return;
                }
                $listing = $this->currentListing($account);
                $account->update([
                    'test_status' => BufferAccount::TEST_STATUS_READY,
                    'test_video_s3_key' => $key,
                    'test_caption' => $listing->details,
                ]);
            });
        } catch (Throwable $e) {
            $this->markGenerationFailed($accountId, $token, $e);
        }
    }

    public function markGenerationFailed(int $accountId, ?string $token, ?Throwable $error): void
    {
        DB::transaction(function () use ($accountId, $token, $error) {
            $account = BufferAccount::query()->lockForUpdate()->find($accountId);
            if ($this->matches($account, $token, BufferAccount::TEST_STATUS_GENERATING)) {
                $account->update([
                    'test_status' => BufferAccount::TEST_STATUS_FAILED,
                    'test_error' => mb_substr($error?->getMessage() ?? 'Antrean render gagal. Generate ulang video.', 0, 1000),
                ]);
            }
        });
    }

    public function publish(int $accountId, ?string $token, BufferService $buffer): BufferPost
    {
        $account = BufferAccount::findOrFail($accountId);
        $this->assertReady($account, $token);
        $services = $buffer->resolveChannelServices($account); // Read only; do not consume the preview on read failure.

        [$account, $posts, $journal] = DB::transaction(function () use ($accountId, $token, $services) {
            $account = BufferAccount::query()->lockForUpdate()->findOrFail($accountId);
            $listing = $this->assertReady($account, $token);
            $videoUrl = BufferVideoReference::publicUrl($account->test_video_s3_key);
            $posts = array_map(fn ($id) => [
                'lokerGianyarListingId' => $listing->id,
                'lokerGianyarFingerprint' => $listing->contentFingerprint(),
                'channelId' => $id,
                'channelService' => $services[$id] ?? null,
                'text' => $listing->details,
                'videoUrl' => $videoUrl,
                'now' => true,
            ], $account->getSelectedChannelIds());

            // Consume the confirmed preview before I/O. Even if the request or
            // worker dies, neither another click nor a retry can resend it.
            $account->update([
                'test_status' => BufferAccount::TEST_STATUS_LOKER_SUBMITTED,
                'test_error' => 'Permintaan sedang diproses atau hasilnya belum diketahui. Periksa riwayat Buffer sebelum mencoba lagi.',
            ]);
            $journal = BufferPost::create([
                'buffer_account_id' => $account->id,
                'loker_gianyar_listing_id' => $listing->id,
                'other_product_kind' => BufferAccount::PRODUCT_LOKER_GIANYAR,
                'video_s3_key' => $account->test_video_s3_key,
                'status' => BufferPost::STATUS_HELD,
                'processing_stage' => 'manual_loker_submission',
                'attempt_count' => 1,
                'started_at' => now(),
                'error_message' => 'Hasil kirim belum diketahui; jangan kirim ulang tanpa memeriksa Buffer.',
            ]);

            return [$account, $posts, $journal];
        });

        try {
            $results = $buffer->createPostBatch($account, $posts, manualLokerTest: true);
            $ok = collect($results)->whereNotNull('postId')->first();
            $journal->update([
                'channel_results' => $results,
                'status' => $ok ? BufferPost::STATUS_POSTED : BufferPost::STATUS_HELD,
                'processing_stage' => 'manual_loker_result',
                'buffer_update_id' => $ok['postId'] ?? null,
                'posted_at' => $ok ? now() : null,
                'error_message' => $ok ? null : 'Tidak ada ID posting yang dikonfirmasi Buffer.',
            ]);
        } catch (Throwable $e) {
            $journal->update(['error_message' => mb_substr('Hasil tidak terkonfirmasi; periksa Buffer. '.$e->getMessage(), 0, 950)]);
        }

        DB::transaction(function () use ($accountId, $token, $journal) {
            $account = BufferAccount::query()->lockForUpdate()->find($accountId);
            if (! $this->matches($account, $token, BufferAccount::TEST_STATUS_LOKER_SUBMITTED)) {
                return;
            }
            if ($journal->status === BufferPost::STATUS_POSTED && $journal->failedChannelCount() === 0) {
                $account->clearTestState();
            } else {
                $account->update(['test_error' => 'Tidak semua channel terkonfirmasi. Periksa riwayat Buffer #'.$journal->id.'; preview ini tidak dapat dikirim ulang.']);
            }
        });

        return $journal;
    }

    private function currentListing(BufferAccount $account): LokerGianyarListing
    {
        $preview = $account->test_loker_preview;
        $listing = LokerGianyarListing::query()->postable()->mediaAvailable()->find($preview['listing_id'] ?? 0);
        if (! $account->promote_loker_gianyar || ! $listing || $listing->contentFingerprint() !== ($preview['fingerprint'] ?? null)) {
            throw new RuntimeException('Lowongan berubah, kedaluwarsa, atau sudah tidak tersedia. Pilih dan generate ulang.');
        }

        return $listing;
    }

    private function assertReady(BufferAccount $account, ?string $token): LokerGianyarListing
    {
        if (! $this->matches($account, $token, BufferAccount::TEST_STATUS_READY) || blank($account->test_video_s3_key)) {
            throw new RuntimeException('Preview belum siap, sudah diganti, atau sudah dikirim.');
        }
        if ($account->getSelectedChannelIds() === [] || $account->getSelectedChannelIds() !== ($account->test_loker_preview['channels'] ?? [])) {
            throw new RuntimeException('Pilih channel Buffer. Jika pilihan berubah, generate ulang preview.');
        }

        return $this->currentListing($account);
    }

    private function matches(?BufferAccount $account, ?string $token, string $status): bool
    {
        return $token !== null && $account?->test_product_kind === BufferAccount::PRODUCT_LOKER_GIANYAR
            && $account->test_status === $status && ($account->test_loker_preview['token'] ?? null) === $token;
    }
}
