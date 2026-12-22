<?php

namespace Database\Factories;

use App\Models\BufferAccount;
use App\Models\BufferPostSlot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BufferPostSlot>
 */
class BufferPostSlotFactory extends Factory
{
    protected $model = BufferPostSlot::class;

    public function definition(): array
    {
        return [
            'buffer_account_id' => BufferAccount::factory(),
            'scheduled_at' => now()->addHours(1),
            'claimed_at' => null,
            'buffer_post_id' => null,
        ];
    }

    public function due(): static
    {
        // Within the last 5 minutes — eligible for buffer:auto-post claim.
        return $this->state(fn () => [
            'scheduled_at' => now()->subMinutes(1),
            'claimed_at' => null,
        ]);
    }

    public function claimed(): static
    {
        return $this->state(fn () => ['claimed_at' => now()]);
    }
}
