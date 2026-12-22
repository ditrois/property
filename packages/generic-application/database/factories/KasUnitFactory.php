<?php

namespace Database\Factories;

use App\Models\KasUnit;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<KasUnit>
 */
class KasUnitFactory extends Factory
{
    protected $model = KasUnit::class;

    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'name' => Str::title($name),
            'slug' => Str::slug($name),
        ];
    }
}
