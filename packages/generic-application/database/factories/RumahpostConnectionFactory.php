<?php

namespace Database\Factories;

use App\Models\RumahpostConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RumahpostConnection>
 */
class RumahpostConnectionFactory extends Factory
{
    protected $model = RumahpostConnection::class;

    public function definition(): array
    {
        return [
            'user_id' => fn () => User::factory(),
            'rumahpost_agent_id' => (string) fake()->unique()->numberBetween(1000, 9999),
            'agent_name' => fake()->name(),
            'agent_email' => fake()->unique()->safeEmail(),
            'access_token' => 'rp_'.fake()->sha256(),
            'plan_code' => 'pro',
            'max_active_listings' => 30,
            'connected_at' => now(),
        ];
    }

    /** A connection whose plan has lapsed: RumahPost archives everything. */
    public function withoutPlan(): static
    {
        return $this->state(fn () => [
            'plan_code' => null,
            'max_active_listings' => null,
        ]);
    }
}
