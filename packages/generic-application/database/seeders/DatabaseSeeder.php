<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use LogicException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('Reference seeding is restricted to disposable local/testing databases.');
        }

        // Never provision named staff accounts or reusable passwords from Git.
        // Existing accounts are untouched; user setup is a separate admin action.
        $this->call([
            PropertyCategorySeeder::class,
            LocationSeeder::class,
            SocialMediaSeeder::class,
        ]);
    }
}
