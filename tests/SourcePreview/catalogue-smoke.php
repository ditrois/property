<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\Filament\DashboardPanelProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

require getenv('PROPERTY_SOURCE_PREVIEW_AUTOLOAD') ?: dirname(__DIR__, 2).'/vendor/autoload.php';

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

try {
    if (getenv('PROPERTY_SOURCE_PREVIEW_SEALED') === '1') {
        foreach (['.git', 'config', '.env', 'database/migrations', 'routes/console.php', 'resources/views/home.blade.php'] as $excluded) {
            check(! file_exists(dirname(__DIR__, 2).'/'.$excluded), 'An excluded path is still present in the sealed filesystem view.');
        }
    }

    // Probe known source handles without reading any contents. These are also
    // allowed to be completely absent in the future standalone candidate.
    foreach (['config/media.php', 'routes/console.php', 'app/Providers/AppServiceProvider.php'] as $privatePath) {
        $handle = @fopen(dirname(__DIR__, 2).'/'.$privatePath, 'rb');
        if (is_resource($handle)) {
            fclose($handle);
            throw new RuntimeException('Private source remains readable in the preview sandbox.');
        }
    }

    // The process runner also blocks network syscalls. This probe is TEST-NET only.
    $probe = @stream_socket_client('tcp://192.0.2.1:9', $errno, $error, 0.25, STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT);
    if (is_resource($probe)) {
        fclose($probe);
        throw new RuntimeException('Network sandbox did not block socket creation/connect.');
    }
    $deniedErrors = PHP_OS_FAMILY === 'Linux' ? [1, 13, 101] : [1, 13];
    check(in_array($errno, $deniedErrors, true), 'Network sandbox must deny connect, not merely time out.');

    $app = require dirname(__DIR__, 2).'/bootstrap/source-preview.php';
    $console = $app->make(ConsoleKernel::class);
    $console->bootstrap();
    check($app->environment('testing'), 'Preview must never boot in production.');
    check(config('database.default') === 'sqlite' && config('database.connections.sqlite.database') === ':memory:', 'Only in-memory SQLite is permitted.');
    check(! $app->providerIsLoaded(AppServiceProvider::class), 'Production service provider loaded.');
    check(! $app->providerIsLoaded(DashboardPanelProvider::class), 'Private dashboard provider loaded.');
    check($app->make(Schedule::class)->events() === [], 'Preview registered scheduled jobs.');
    foreach (['issues:maintain', 'recurring-issues:run', 'buffer:auto-post', 'lelang:sync'] as $command) {
        check(! array_key_exists($command, $console->all()), 'Preview discovered an operational command.');
    }

    try {
        Http::get('https://integration-test.example.test/');
        throw new RuntimeException('Laravel HTTP did not reject an unexpected request.');
    } catch (Throwable $exception) {
        $cause = $exception;
        while ($cause !== null && ! $cause instanceof StrayRequestException) {
            $cause = $cause->getPrevious();
        }
        if ($cause === null) {
            throw $exception;
        }
    }

    require __DIR__.'/catalogue-schema.php';
    check(! Schema::hasTable('users'), 'Synthetic catalogue incorrectly includes an account table.');

    check($app['view']->getFinder()->getPaths() === [
        resource_path('views/source-preview/catalogue'),
    ], 'Preview can reach the live catalogue templates.');

    $publishedSlug = 'synthetic-preview-listed-property';
    $draftSlug = 'synthetic-preview-unpublished-draft';
    $hiddenSlug = 'synthetic-hidden-price';
    $category = DB::table('property_categories')->insertGetId(['name' => 'Rumah', 'full_path' => 'Rumah']);
    $location = DB::table('locations')->insertGetId(['name' => 'Preview', 'full_path' => 'Preview']);
    $base = ['type' => 'Dijual', 'category_id' => $category, 'location_id' => $location];
    $publishedId = DB::table('properties')->insertGetId($base + [
        'title' => 'Synthetic Preview Listed Property',
        'slug' => $publishedSlug, 'status' => 'Published', 'priority' => 'High Priority',
    ]);
    $draftId = DB::table('properties')->insertGetId($base + [
        'title' => 'Synthetic Preview Unpublished Draft',
        'slug' => $draftSlug, 'status' => 'Draft',
    ]);
    DB::table('properties')->insert($base + [
        'title' => 'Synthetic Hidden Price Rp 742300111', 'slug' => $hiddenSlug,
        'status' => 'Published', 'hide_price' => true,
        'harga_jual' => 742300111, 'harga_global' => 742300111,
        'selling_points' => json_encode(['Deal: Rp 742300111'], JSON_THROW_ON_ERROR),
    ]);
    DB::statement('PRAGMA query_only = ON');
    try {
        DB::table('properties')->where('id', $publishedId)->update(['status' => 'Draft']);
        throw new RuntimeException('SQLite accepted a write after fixture setup.');
    } catch (QueryException $exception) {
        check((int) ($exception->errorInfo[1] ?? 0) === 8, 'SQLite did not report a read-only database.');
    }

    $http = $app->make(HttpKernel::class);
    $request = function (string $method, string $uri) use ($http): Response {
        $request = Request::create('http://preview.example.test'.$uri, $method);
        $response = $http->handle($request);
        $http->terminate($request, $response);

        return $response;
    };

    foreach (['/up', '/', '/properties', '/properties/'.$publishedSlug, '/sitemap.xml'] as $uri) {
        $response = $request('GET', $uri);
        check($response->getStatusCode() === 200, $uri.' failed with status '.$response->getStatusCode());
        check(! str_contains((string) $response->getContent(), 'Synthetic Preview Unpublished Draft'), $uri.' exposed an unpublished draft.');
        if (in_array($uri, ['/', '/properties', '/properties/'.$publishedSlug], true)) {
            $body = (string) $response->getContent();
            check(str_contains($body, 'Synthetic Preview Listed Property'), $uri.' did not render the synthetic record.');
            check(str_contains($body, 'Katalog sintetis') && ! preg_match('~(?:https?:)?//(?:wa\.me|[^"\s]*unsplash\.com|[^"\s]*ditrois\.com)~i', $body), $uri.' used a live theme, contact link, or third-party media.');
        }
    }
    $searched = $request('GET', '/properties?search=Synthetic+Preview+Listed');
    check($searched->getStatusCode() === 200 && str_contains((string) $searched->getContent(), 'Synthetic Preview Listed Property'), 'Search did not return the published record.');
    $draftSearch = $request('GET', '/properties?search=Synthetic+Preview+Unpublished');
    check($draftSearch->getStatusCode() === 200 && ! str_contains((string) $draftSearch->getContent(), 'Synthetic Preview Unpublished Draft'), 'Search exposed a draft.');
    foreach ([$draftSlug, (string) $draftId] as $draftKey) {
        check($request('GET', '/properties/'.$draftKey)->getStatusCode() === 404, 'Direct URL exposed an unpublished listing.');
    }
    $legacy = $request('GET', '/properties/'.$publishedId);
    check($legacy->getStatusCode() === 301 && str_ends_with((string) $legacy->headers->get('Location'), '/properties/'.$publishedSlug), 'Published legacy link did not redirect to its slug.');
    $hidden = $request('GET', '/properties/'.$hiddenSlug);
    check($hidden->getStatusCode() === 200 && ! str_contains((string) $hidden->getContent(), '742300111'), 'Property detail disclosed a hidden price.');
    $sitemap = (string) $request('GET', '/sitemap.xml')->getContent();
    check(str_contains($sitemap, $publishedSlug) && ! str_contains($sitemap, $draftSlug), 'Sitemap visibility is inconsistent.');
    check($request('POST', '/properties')->getStatusCode() === 405, 'Preview did not reject a write method.');
    foreach (['/dashboard', '/api/people', '/api/transactions', '/oauth/rumahpost/redirect'] as $uri) {
        check($request('GET', $uri)->getStatusCode() === 404, 'Private route registered: '.$uri);
    }

    if (getenv('PROPERTY_SOURCE_PREVIEW_TRACE') === '1') {
        $root = base_path().DIRECTORY_SEPARATOR;
        $files = get_included_files();
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            resource_path('views/source-preview/catalogue'),
            FilesystemIterator::SKIP_DOTS,
        )) as $view) {
            check($view->isFile() && ! $view->isLink(), 'Unexpected preview view entry.');
            $files[] = $view->getPathname();
        }
        $projectFiles = [];
        foreach ($files as $file) {
            if (str_starts_with($file, $root) && ! str_starts_with($file, $root.'vendor/')) {
                $path = substr($file, strlen($root));
                check(preg_match('~^[a-zA-Z0-9_./-]+$~D', $path) === 1, 'Unexpected project path in dependency trace.');
                $projectFiles[$path] = true;
            }
        }
        ksort($projectFiles);
        foreach (array_keys($projectFiles) as $file) {
            echo "SOURCE_PREVIEW_FILE=$file\n";
        }
    }

    echo "PASS: isolated Laravel boot, synthetic SQLite schema, catalogue rendering/search, draft isolation, no private providers/routes/schedules, and network denied.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage().PHP_EOL);
    exit(1);
}
