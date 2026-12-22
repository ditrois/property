<?php

namespace Database\Seeders;

use App\Models\PropertyCategory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class PropertyCategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = [
            [
                'name' => 'Tanah',
                'slug' => 'tanah',
                'children' => [
                    ['name' => 'Tanah Kavlingan', 'slug' => 'tanah-kavlingan'],
                    ['name' => 'Tanah Milik Pribadi', 'slug' => 'tanah-milik-pribadi'],
                ],
            ],
            [
                'name' => 'Rumah/Bangunan',
                'slug' => 'rumah-bangunan',
                'children' => [
                    ['name' => 'Rumah Indent', 'slug' => 'rumah-indent'],
                    ['name' => 'Rumah Cluster', 'slug' => 'rumah-cluster'],
                    ['name' => 'Rumah Second', 'slug' => 'rumah-second'],
                    ['name' => 'Bangunan Mangkrak', 'slug' => 'bangunan-mangkrak'],
                    ['name' => 'Rumah Dalam Proses', 'slug' => 'rumah-dalam-proses'],
                ],
            ],
        ];

        foreach ($categories as $categoryData) {
            $parent = PropertyCategory::create([
                'name' => $categoryData['name'],
                'slug' => $categoryData['slug'],
                'parent_id' => null,
            ]);

            foreach ($categoryData['children'] as $childData) {
                PropertyCategory::create([
                    'name' => $childData['name'],
                    'slug' => $childData['slug'],
                    'parent_id' => $parent->id,
                ]);
            }
        }
    }
}
