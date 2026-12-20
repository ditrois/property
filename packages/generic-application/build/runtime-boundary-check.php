<?php
declare(strict_types=1);

namespace App\Services {
    final class SyntheticAdapterFixture { public const VALUE = 'synthetic'; }
    final class OtherSyntheticAdapterFixture {}
}

namespace {
    function boundary(bool $value, string $reason): void { if (! $value) { throw new \RuntimeException($reason); } }
    function rejected(\Closure $action): void {
        try { $action(); } catch (\RuntimeException) { return; }
        throw new \RuntimeException('Missing/private configuration was accepted');
    }
    $root = dirname(__DIR__);
    require $root.'/vendor/autoload.php';
    $app = (require __DIR__.'/boot.php')($argv[1], $argv[2]);
    $fixture = config('runtime_private');
    boundary(is_array($fixture) && ($fixture['adapters'] ?? []) === [] && ($fixture['schedules'] ?? []) === [], 'Public fixtures must not activate private adapters or schedules');
    foreach (['app/Filament/Pages/FbMarketplaceInventory.php', 'resources/views/filament/pages/fb-marketplace-inventory.blade.php'] as $name) {
        boundary(preg_match('/->link\([0-9]+\)/', file_get_contents($root.'/'.$name)) === 0, 'Literal operating record lookup in source');
    }
    $profiles = array_filter($fixture['texts'], fn ($key) => str_starts_with($key, 'profile_'), ARRAY_FILTER_USE_KEY);
    boundary(count($profiles) === 12 && count(array_unique($profiles)) === 12, 'Expected unique synthetic profile selectors');
    foreach ($profiles as $key => $value) {
        boundary(str_starts_with($value, 'synthetic-profile-') && \App\Support\RuntimePolicy::text('texts.'.$key) === $value, 'Operator data must not be a public default');
    }
    $lookups = array_filter($fixture['integers'], fn ($key) => str_starts_with($key, 'lookup_'), ARRAY_FILTER_USE_KEY);
    boundary(count($lookups) === 4, 'Expected synthetic record lookup fixtures');
    foreach ($lookups as $key => $value) boundary($value >= 10000 && \App\Support\RuntimePolicy::integer('integers.'.$key) === $value, 'Use synthetic lookup identifiers');
    config(['runtime_private' => []]);
    rejected(fn () => \App\Support\RuntimePolicy::text('texts.profile_0001'));
    rejected(fn () => \App\Support\RuntimePolicy::integer('integers.lookup_0001'));
    rejected(fn () => \App\Support\PrivateAdapters::className('adapter_0001'));
    $events = app(\Illuminate\Console\Scheduling\Schedule::class)->events();
    \App\Support\RuntimeSchedule::register([]);
    boundary(app(\Illuminate\Console\Scheduling\Schedule::class)->events() === $events, 'Absent private configuration must not register cron events');
    config(['runtime_private.adapters' => ['adapter_0001' => \App\Services\SyntheticAdapterFixture::class]]);
    $instance = new \App\Services\SyntheticAdapterFixture;
    $app->instance(\App\Services\SyntheticAdapterFixture::class, $instance);
    $provider = new \App\Providers\PrivateAdapterProvider($app);
    $provider->register(); $provider->register();
    boundary($app->make(\App\PrivateAdapters\Adapter0001::class) === $instance, 'Typed aliases must retain original container bindings');
    boundary(\App\Support\PrivateAdapters::constant('adapter_0001', 'VALUE') === 'synthetic', 'Adapter constant resolution drift');
    config(['runtime_private.adapters.adapter_0001' => \App\Services\OtherSyntheticAdapterFixture::class]);
    rejected(fn () => $provider->register());
    boundary(\Illuminate\Support\Facades\Http::recorded()->count() === 0, 'Unexpected HTTP request');
    echo json_encode(['synthetic_profile_selectors' => count($profiles), 'synthetic_record_lookups' => count($lookups),
        'private_defaults_present' => false, 'missing_config_fails_closed' => true, 'typed_container_alias_checked' => true,
        'external_requests' => 0, 'real_posts' => 0, 'deployment_allowed' => false], JSON_THROW_ON_ERROR).PHP_EOL;
}
