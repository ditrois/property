<?php

namespace Database\Factories;

use App\Models\People;
use App\Models\Property;
use App\Models\RiwayatCekLokasi;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RiwayatCekLokasi>
 */
class RiwayatCekLokasiFactory extends Factory
{
    protected $model = RiwayatCekLokasi::class;

    public function definition(): array
    {
        return [
            'buyer_id' => fn () => People::factory()->buyer(),
            'property_id' => fn () => Property::factory(),
            'cek_at' => fake()->dateTimeBetween('-3 months', 'now'),
            'note' => fake()->optional()->sentence(),
        ];
    }
}
