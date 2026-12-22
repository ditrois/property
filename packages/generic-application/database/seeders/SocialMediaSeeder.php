<?php

namespace Database\Seeders;

use App\Models\SocialMedia;
use Illuminate\Database\Seeder;

class SocialMediaSeeder extends Seeder
{
    public function run(): void
    {
        $platforms = [
            // Only Facebook Marketplace is mandatory (wajib=true) — the sosmed
            // role posting admin properties only needs the marketplace link.
            // Every other channel is optional (issue #356).
            [
                'name' => 'Instagram',
                'url' => 'https://instagram.com',
                'icon' => 'heroicon-o-camera',
                'note' => 'Instagram posts and stories',
                'wajib' => false,
            ],
            [
                'name' => 'Facebook Reels',
                'url' => 'https://facebook.com',
                'icon' => 'heroicon-o-film',
                'note' => 'Facebook Reels content',
                'wajib' => false,
            ],
            [
                'name' => 'Thread',
                'url' => 'https://threads.net',
                'icon' => 'heroicon-o-chat-bubble-left-right',
                'note' => 'Threads by Meta',
                'wajib' => false,
            ],
            [
                'name' => 'Facebook Marketplace',
                'url' => 'https://www.facebook.com/marketplace',
                'icon' => 'heroicon-o-shopping-bag',
                'note' => 'Facebook Marketplace listings',
                'wajib' => true,
            ],
            [
                'name' => 'TikTok',
                'url' => 'https://tiktok.com',
                'icon' => 'heroicon-o-musical-note',
                'note' => 'TikTok videos',
                'wajib' => false,
            ],
        ];

        foreach ($platforms as $platform) {
            SocialMedia::updateOrCreate(
                ['name' => $platform['name']],
                $platform
            );
        }
    }
}
