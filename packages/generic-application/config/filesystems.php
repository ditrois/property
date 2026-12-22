<?php

$nativeR2Configured = (bool) array_filter([
    env('R2_ENDPOINT'), env('R2_ACCESS_KEY_ID'), env('R2_SECRET_ACCESS_KEY'),
    env('R2_PUBLIC_BUCKET'), env('R2_PRIVATE_BUCKET'), env('R2_PUBLIC_URL'),
]);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

        // Optional native R2 disks. Cloud attachments may still override these;
        // neither disk is selected until the media role is explicitly changed.
        ...($nativeR2Configured ? [
            'r2_public' => [
                'driver' => 's3',
                'native_r2' => true,
                'key' => env('R2_ACCESS_KEY_ID'),
                'secret' => env('R2_SECRET_ACCESS_KEY'),
                'region' => 'auto',
                'bucket' => env('R2_PUBLIC_BUCKET'),
                'endpoint' => env('R2_ENDPOINT'),
                'url' => env('R2_PUBLIC_URL'),
                'bucket_visibility' => 'public',
                'use_path_style_endpoint' => false,
                'throw' => false,
                'report' => false,
            ],

            'r2_private' => [
                'driver' => 's3',
                'native_r2' => true,
                'key' => env('R2_ACCESS_KEY_ID'),
                'secret' => env('R2_SECRET_ACCESS_KEY'),
                'region' => 'auto',
                'bucket' => env('R2_PRIVATE_BUCKET'),
                'endpoint' => env('R2_ENDPOINT'),
                // Private files are served through authorized routes/signed URLs.
                'url' => null,
                'bucket_visibility' => 'private',
                'use_path_style_endpoint' => false,
                'throw' => false,
                'report' => false,
            ],
        ] : []),

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
