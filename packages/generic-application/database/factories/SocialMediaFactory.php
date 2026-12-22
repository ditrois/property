<?php

namespace Database\Factories;

use App\Models\SocialMedia;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SocialMedia>
 */
class SocialMediaFactory extends Factory
{
    protected $model = SocialMedia::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->randomElement([
                'Instagram', 'Facebook', 'TikTok', 'X', 'Threads', 'YouTube',
            ]),
            'url' => 'https://' . fake()->domainName(),
            'icon' => 'si-instagram',
        ];
    }
}
