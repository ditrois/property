<?php

namespace Database\Factories;

use App\Models\People;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<People>
 */
class PeopleFactory extends Factory
{
    protected $model = People::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'whatsapp_number' => '+62' . fake()->numerify('8##########'),
            'category' => 'Buyer',
        ];
    }

    public function buyer(): static
    {
        return $this->state(fn () => ['category' => 'Buyer']);
    }

    public function owner(): static
    {
        return $this->state(fn () => ['category' => 'Owner']);
    }

    public function broker(): static
    {
        return $this->state(fn () => ['category' => 'Broker']);
    }

    public function notaris(): static
    {
        return $this->state(fn () => ['category' => 'Notaris']);
    }
}
