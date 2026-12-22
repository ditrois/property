<?php

namespace Database\Factories;

use App\Models\BufferAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BufferAccount>
 */
class BufferAccountFactory extends Factory
{
    protected $model = BufferAccount::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->company() . ' Buffer',
            'access_token' => 'buffer_test_token_' . fake()->bothify('????????????'),
            'organization_id' => fake()->bothify('org_????????????????'),
            'channel_ids' => ['ch_a', 'ch_b'],
            'posts_per_day' => 3,
            'is_active' => true,
            'connected_at' => now(),
        ];
    }

    public function active(): static
    {
        return $this->state(fn () => ['is_active' => true]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
