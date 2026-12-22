<?php

namespace App\Services;

use Illuminate\Concurrency\ProcessDriver;
use Illuminate\Contracts\Concurrency\Driver;
use Illuminate\Process\Factory;
use Illuminate\Process\InvokedProcessPool;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Independent PHP processes avoid sharing SDK streams or database connections. */
class MediaMigrationBatch
{
    public const OBJECTS_PER_WORKER = 16;

    private Driver $driver;

    private ?Factory $processFactory = null;

    public function __construct(?Driver $driver = null)
    {
        if ($driver !== null) {
            $this->driver = $driver;

            return;
        }
        $this->processFactory = new class extends Factory
        {
            public array $startedProcesses = [];

            public function newPendingProcess()
            {
                return (new class($this) extends PendingProcess
                {
                    public function start(array|string|null $command = null, ?callable $output = null)
                    {
                        $process = parent::start($command, $output);
                        $this->factory->startedProcesses[] = $process;

                        return $process;
                    }
                })->timeout(300);
            }
        };
        $this->driver = new ProcessDriver($this->processFactory);
    }

    public function run(array $objects, string $publicName, string $privateName, bool $verify, string $owner, ?string $rollbackSource = null, int $concurrency = 8): void
    {
        if ($objects === [] || $concurrency < 1 || $concurrency > 8 || count($objects) > $concurrency * self::OBJECTS_PER_WORKER
            || ($rollbackSource !== null && ! in_array($rollbackSource, ['r2_public', 'r2_private'], true))) {
            throw new RuntimeException('Invalid bounded migration batch.');
        }
        $frozen = (bool) Cache::get('media:migration:frozen', false);
        $draining = (bool) Cache::get('media:migration:draining', false);
        $window = Cache::get('media:migration:window');
        $tasks = [];
        foreach (array_chunk($objects, (int) ceil(count($objects) / $concurrency)) as $group) {
            $tasks[] = static function () use ($group, $publicName, $privateName, $verify, $owner, $rollbackSource, $frozen, $draining, $window): array {
                $checkWindow = static function () use ($owner, $rollbackSource, $verify, $frozen, $draining, $window): void {
                    if (! Cache::restoreLock('media:migrate:2594', $owner)->isOwnedByCurrentProcess()
                        || (bool) Cache::get('media:migration:frozen', false) !== $frozen
                        || (bool) Cache::get('media:migration:draining', false) !== $draining
                        || Cache::get('media:migration:window') !== $window
                        || ($rollbackSource !== null && (! $frozen || ! $draining))
                        || ($rollbackSource === null && ! $verify && (media_disk_name() !== 's3' || media_disk_name('private') !== 's3'))) {
                        throw new RuntimeException('Migration lock, write window, or source roles changed.');
                    }
                };
                $checkWindow();
                $previous = config('media.migration_copy', false);
                try {
                    config(['media.migration_copy' => true]);
                    $aws = Storage::disk('s3');
                    $public = Storage::disk($publicName);
                    $private = Storage::disk($privateName);
                    MediaMigration::assertDisks($aws, $public, $private);
                    $migration = $rollbackSource === null
                        ? new MediaMigration($aws, $public, $private)
                        : new MediaMigration(Storage::disk($rollbackSource), $aws, $aws, $private, true);
                    $keys = [];
                    foreach ($group as $object) {
                        $checkWindow();
                        $migration->transfer($object, $verify);
                        $keys[] = $object['key'];
                    }

                    return $keys;
                } finally {
                    config(['media.migration_copy' => $previous]);
                }
            };
        }
        // A failed child leaves receipts intact. The caller advances its cursor
        // only after every child succeeds, so retries cannot skip a partial batch.
        try {
            if (array_merge(...$this->driver->run($tasks)) !== array_column($objects, 'key')) {
                throw new RuntimeException('Migration worker results do not match the requested batch.');
            }
        } finally {
            // A timed-out child must not outlive the parent's exclusive lock.
            if ($this->processFactory !== null) {
                (new InvokedProcessPool($this->processFactory->startedProcesses))->stop(0);
                $this->processFactory->startedProcesses = [];
            }
        }
    }
}
