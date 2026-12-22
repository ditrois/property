<?php

namespace App\Providers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;

class SourcePreviewServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Do not register the production media or dashboard providers here.
        config([
            'cache.default' => 'array',
            'session.driver' => 'array',
            'mail.default' => 'array',
            'queue.default' => 'sync',
            'filesystems.default' => 'local',
            'media.default_disk' => 'local',
            'media.public_disk' => 'public',
            'media.private_disk' => 'local',
            'view.paths' => [resource_path('views/source-preview/catalogue')],
        ]);

        $this->app['view']->getFinder()->setPaths(config('view.paths'));
        Http::preventStrayRequests();
    }
}
