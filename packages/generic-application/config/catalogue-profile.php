<?php

// An empty profile is suitable for a synthetic build. The operator supplies
// the live brand and contact configuration outside the published source.
return [
    'name' => env('CATALOGUE_NAME', 'Property Catalogue'),
    'whatsapp' => env('CATALOGUE_WHATSAPP'),
    'auction_whatsapp' => env('CATALOGUE_AUCTION_WHATSAPP'),
    'tiktok' => env('CATALOGUE_TIKTOK_URL'),
    'instagram' => env('CATALOGUE_INSTAGRAM_URL'),
    'external_assets' => env('CATALOGUE_EXTERNAL_ASSETS', false),
];
