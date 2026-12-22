<?php

namespace Database\Factories;

use App\Models\BufferAccount;
use App\Models\BufferPost;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BufferPost>
 */
class BufferPostFactory extends Factory
{
    protected $model = BufferPost::class;

    public function definition(): array
    {
        return [
            'buffer_account_id' => BufferAccount::factory(),
            'property_id' => Property::factory(),
            'seratus_product_kode' => null,
            'other_product_kind' => null,
            'status' => BufferPost::STATUS_PENDING,
            'buffer_update_id' => null,
            'video_s3_key' => null,
            'error_message' => null,
            'processing_stage' => 'scheduled',
            'channel_results' => null,
            'attempt_count' => 0,
            'scheduled_at' => now()->addHour(),
            'started_at' => null,
            'posted_at' => null,
            'failed_at' => null,
        ];
    }

    /**
     * A Seratus Art product post: no property, tracked by product code.
     */
    public function seratus(string $kode): static
    {
        return $this->state(fn () => [
            'property_id' => null,
            'seratus_product_kode' => $kode,
        ]);
    }

    /**
     * A "Produk Lain" promo post: no property, tracked by product kind.
     */
    public function otherProduct(string $kind): static
    {
        return $this->state(fn () => [
            'property_id' => null,
            'other_product_kind' => $kind,
        ]);
    }

    public function posted(): static
    {
        return $this->state(fn () => [
            'status' => BufferPost::STATUS_POSTED,
            'buffer_update_id' => 'upd_'.fake()->bothify('????????'),
            'posted_at' => now(),
            'processing_stage' => 'completed',
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn () => [
            'status' => BufferPost::STATUS_FAILED,
            'error_message' => 'Buffer API HTTP 500',
            'processing_stage' => 'buffer_api',
            'failed_at' => now(),
        ]);
    }
}
