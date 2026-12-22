<?php

return [
    // Keep the preparation release on AWS. Change both roles only after copying.
    'public_disk' => env('MEDIA_PUBLIC_DISK', 's3'),
    'private_disk' => env('MEDIA_PRIVATE_DISK', 's3'),
    // Preserve the pre-migration default when Cloud attaches its first bucket.
    'default_disk' => env('MEDIA_DEFAULT_DISK'),
    'writes_paused' => (bool) env('MEDIA_WRITES_PAUSED', false),
    // Exact former URL bases only; no credentials, signed URLs or wildcards.
    'legacy_url_bases' => array_values(array_filter(array_map('trim', explode(',', (string) env('MEDIA_LEGACY_URL_BASES', ''))))),
    'migration_source_bucket' => \App\Support\RuntimeData::text('extension.texts.T_37902af9948a4e29bf6ac2f0'),
    'public_prefixes' => ['property/photos/', 'property/denah/', 'property/video/', 'property/previews/', 'property/category/', 'jasa-kontraktor/', 'auction-photos/', 'auction/', 'audio/', 'buffer/', 'loker-gianyar/', 'ready-videos/', 'tiktok/'],
    'private_prefixes' => ['property/shm/', 'property/zona/', 'auction/bidang/', 'property/status-confirmations/', 'lelang/agreements/', 'livewire-tmp/', 'exports/rumah123/', 'migration/'],
];
