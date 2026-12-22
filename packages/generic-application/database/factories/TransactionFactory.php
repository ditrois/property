<?php

namespace Database\Factories;

use App\Models\People;
use App\Models\Property;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
{
    protected $model = Transaction::class;

    public function definition(): array
    {
        return [
            'buyer_id' => fn () => People::factory()->buyer(),
            'property_id' => fn () => Property::factory()->published(),
            'status' => Transaction::STATUS_PENDING,
            'total_commission' => fake()->numberBetween(10_000_000, 100_000_000),
            'harga_deal_global' => fake()->numberBetween(500_000_000, 5_000_000_000),
        ];
    }
}
