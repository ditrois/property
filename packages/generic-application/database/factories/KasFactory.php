<?php

namespace Database\Factories;

use App\Models\Kas;
use App\Models\KasUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Kas>
 */
class KasFactory extends Factory
{
    protected $model = Kas::class;

    public function definition(): array
    {
        return [
            'type' => Kas::TYPE_INCOME,
            'amount' => fake()->numberBetween(100_000, 50_000_000),
            'description' => fake()->sentence(3),
            'transaction_date' => fake()->dateTimeBetween('-1 year', 'now')->format('Y-m-d'),
            'category' => Kas::CATEGORY_OTHER,
            'kas_unit_id' => fn () => KasUnit::propertyId(),
        ];
    }

    public function income(): static
    {
        return $this->state(fn () => ['type' => Kas::TYPE_INCOME]);
    }

    public function expense(): static
    {
        return $this->state(fn () => ['type' => Kas::TYPE_EXPENSE]);
    }
}
