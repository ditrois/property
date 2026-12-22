<?php

namespace Database\Factories;

use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Property>
 */
class PropertyFactory extends Factory
{
    protected $model = Property::class;

    public function definition(): array
    {
        return [
            'title' => fake()->unique()->words(3, true),
            'type' => 'Dijual',
            'status' => 'Draft',
            'harga_jual' => fake()->numberBetween(100_000_000, 5_000_000_000),
            'harga_per' => 'are',
            'luas_tanah' => fake()->numberBetween(100, 5000),
            'category_id' => fn () => PropertyCategory::factory(),
            'location_id' => fn () => Location::factory(),
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => [
            'status' => 'Published',
            'verified_at' => now(),
        ]);
    }
}
