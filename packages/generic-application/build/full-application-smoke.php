<?php

declare(strict_types=1);

// The normal application bootstrap, not the synthetic role-matrix harness.
$root = dirname(__DIR__);
$state = realpath($argv[1] ?? '');
$assets = realpath($argv[2] ?? '');
if (PHP_SAPI !== 'cli' || $state === false || $assets === false || scandir($state) !== ['.', '..']) {
    throw new RuntimeException('Empty isolated state and built assets required');
}
foreach (['storage/framework/views', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/logs', 'bootstrap/cache'] as $name) {
    mkdir($state.'/'.$name, 0700, true);
}
$environment = ['APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_URL' => 'http://localhost',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $state.'/database.sqlite',
    'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'null', 'MAIL_MAILER' => 'array',
    'LARAVEL_STORAGE_PATH' => $state.'/storage', 'VIEW_COMPILED_PATH' => $state.'/storage/framework/views'];
foreach (['CONFIG', 'EVENTS', 'PACKAGES', 'ROUTES', 'SERVICES'] as $key) $environment['APP_'.$key.'_CACHE'] = $state.'/bootstrap/cache/'.strtolower($key).'.php';
foreach ($environment as $key => $value) { putenv($key.'='.$value); $_ENV[$key] = $_SERVER[$key] = $value; }
touch($state.'/database.sqlite');
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->usePublicPath($assets);
$app->useEnvironmentPath($state);
$app->loadEnvironmentFrom('nonexistent-environment');
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
set_exception_handler(static function (Throwable $error): never {
    fwrite(STDERR, get_class($error).': '.$error->getMessage().PHP_EOL);
    exit(1);
});
// Public CI has no cloud account configuration. Exercise the real media code
// against a local synthetic disk rather than inheriting the runtime's S3 disk.
mkdir($state.'/storage/media', 0700, true);
$app['config']->set([
    'filesystems.default' => 'public',
    'filesystems.disks.public' => ['driver' => 'local', 'root' => $state.'/storage/media', 'url' => 'http://localhost/storage', 'throw' => true],
    'filesystems.disks.local' => ['driver' => 'local', 'root' => $state.'/storage/media', 'throw' => true],
    'media.public_disk' => 'public', 'media.private_disk' => 'local', 'media.derivative_disk' => 'public',
]);
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Http::fake(static function (): never { throw new RuntimeException('Unexpected external HTTP attempt'); });
Illuminate\Support\Facades\Process::preventStrayProcesses();
Illuminate\Support\Facades\Process::fake(static function (): never { throw new RuntimeException('Unexpected process attempt'); });
Illuminate\Support\Facades\Bus::fake();
if ($kernel->call('migrate', ['--force' => true]) !== 0) throw new RuntimeException('Public schema migration failed');
$count = Illuminate\Support\Facades\DB::table('migrations')->count();
if ($count !== 138) throw new RuntimeException('Public schema count differs');
if (count($app->make(Illuminate\Console\Scheduling\Schedule::class)->events()) !== 0) throw new RuntimeException('Synthetic app activated operational schedules');
$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
$statuses = [];
foreach (['/', '/properties', '/lelang', '/dashboard/login'] as $url) {
    $request = Illuminate\Http\Request::create('http://localhost'.$url, 'GET');
    $response = $http->handle($request);
    $statuses[$url] = $response->getStatusCode();
    $http->terminate($request, $response);
    if ($response->getStatusCode() !== 200) throw new RuntimeException('Public route failed: '.$url);
}
// Hourly template identity must reflect WITA time without an operating catalogue.
$source = new App\Services\RecurringIssues\RecurringTaskSource(__DIR__.'/fixtures/recurring-issues');
$renderer = new App\Services\RecurringIssues\AdminTaskRenderer($source);
$task = $source->manifest('admin')[0];
$task['title'] = 'Synthetic hourly — {{date}} {{time}} WITA';
$early = $renderer->render($task, Carbon\CarbonImmutable::parse('2026-01-01T00:00:00Z'))[0];
$later = $renderer->render($task, Carbon\CarbonImmutable::parse('2026-01-01T01:00:00Z'))[0];
$tomorrow = $renderer->render($task, Carbon\CarbonImmutable::parse('2026-01-01T23:00:00Z'))[0];
if ($early['title'] !== 'Synthetic hourly — 01 January 2026 08:00 WITA'
    || $later['title'] !== 'Synthetic hourly — 01 January 2026 09:00 WITA'
    || $tomorrow['title'] !== 'Synthetic hourly — 02 January 2026 07:00 WITA') {
    throw new RuntimeException('Recurring template WITA time substitution differs');
}
Illuminate\Support\Facades\Bus::assertNothingDispatched();
if (Illuminate\Support\Facades\Http::recorded()->count() !== 0) throw new RuntimeException('HTTP attempt recorded');
echo json_encode(['migrations' => $count, 'schedules' => 0, 'statuses' => $statuses,
    'external_requests' => 0, 'posts' => 0, 'recurring_time_checks' => 3, 'private_operator_input' => false], JSON_THROW_ON_ERROR).PHP_EOL;
