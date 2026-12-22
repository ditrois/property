<?php

namespace Database\Factories;

use App\Models\Property;
use App\Models\SocialMediaPost;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SocialMediaPost>
 */
class SocialMediaPostFactory extends Factory
{
    protected $model = SocialMediaPost::class;

    public function definition(): array
    {
        return [
            'property_id' => fn () => Property::factory()->published(),
            'created_by' => fn () => User::factory(),
            'status' => 'completed',
            'social_media_links' => [],
        ];
    }
}
