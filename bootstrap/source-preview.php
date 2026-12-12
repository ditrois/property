<?php

use App\Http\Middleware\RequireSourcePreviewReadOnly;
use App\Http\Middleware\SetActiveMenu;
use App\Providers\SourcePreviewServiceProvider;
use App\Providers\ViewComposerServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\ApplicationBuilder;
use Illuminate\Foundation\Configuration\Middleware;

// This is a separate test entrypoint. The production bootstrap never loads it.
$statePath = getenv('PROPERTY_SOURCE_PREVIEW_STATE');
if (getenv('APP_ENV') !== 'testing'
    || getenv('DB_CONNECTION') !== 'sqlite'
    || getenv('DB_DATABASE') !== ':memory:'
    || ! is_string($statePath)
    || ! str_starts_with($statePath, DIRECTORY_SEPARATOR)
    || ! is_dir($statePath)
    || is_file($statePath.'/.env')
    || is_file($statePath.'/.env.testing')) {
    throw new RuntimeException('Source preview requires a clean synthetic testing environment and an in-memory database.');
}

foreach (['CONFIG', 'SERVICES', 'PACKAGES', 'ROUTES', 'EVENTS'] as $cache) {
    $cachePath = getenv('APP_'.$cache.'_CACHE');
    if ($cachePath !== false && $cachePath !== $statePath.'/cache/'.strtolower($cache).'.php') {
        throw new RuntimeException('Source preview cache paths must remain inside its synthetic state directory.');
    }
}

$app = new Application(dirname(__DIR__));
$app->useEnvironmentPath($statePath);
$app->useStoragePath($statePath.'/storage');
$app->useBootstrapPath($statePath.'/bootstrap');
$app->useConfigPath(__DIR__.'/source-preview-config');

return (new ApplicationBuilder($app))
    ->withKernels()
    ->withProviders([SourcePreviewServiceProvider::class, ViewComposerServiceProvider::class], withBootstrapProviders: false)
    ->withRouting(web: __DIR__.'/../routes/source-preview.php', health: '/up')
    ->withExceptions()
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(RequireSourcePreviewReadOnly::class);
        $middleware->web(append: [SetActiveMenu::class]);
    })
    ->create();
