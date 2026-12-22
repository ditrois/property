<?php

namespace Database\Factories;

use App\Models\Audio;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Audio>
 */
class AudioFactory extends Factory
{
    protected $model = Audio::class;

    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'category' => Audio::CATEGORY_BALI,
            'file_path' => 'audio/' . fake()->slug() . '.mp3',
            'is_active' => true,
        ];
    }

    public function category(string $category): static
    {
        return $this->state(fn () => ['category' => $category]);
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
