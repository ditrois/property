<?php

namespace App\Console\Commands;

use App\Services\MediaMigration;
use App\Services\MediaMigrationBatch;
use App\Support\MediaStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MigrateMedia extends Command
{
    protected $signature = 'media:migrate {--execute : Copy and record verified objects; otherwise inventory only}
        {--verify : Re-read destinations against existing receipts; never overwrite media}
        {--reconcile : Require a frozen window and compare complete source/destination key sets}
        {--reset : Start a fresh pass, retaining per-object receipts}
        {--limit=500 : Maximum objects per bounded run} {--concurrency=1 : Independent processes, from 1 to 8}
        {--public-disk=r2_public} {--private-disk=r2_private}';

    protected $description = 'Inventory, copy, and verify Property media without deleting AWS source files';

    public function handle(): int
    {
        MediaStorage::configureR2Disks();
        $source = Storage::disk('s3');
        $execute = (bool) $this->option('execute');
        $verify = (bool) $this->option('verify');
        $reconcile = (bool) $this->option('reconcile');
        $limit = max(1, min(2000, (int) $this->option('limit')));
        $concurrency = max(1, min(8, (int) $this->option('concurrency')));
        $batchSize = $concurrency === 1 ? 1 : $concurrency * MediaMigrationBatch::OBJECTS_PER_WORKER;
        if (! $execute && ! $verify && ! $reconcile) {
            $count = 0;
            $bytes = 0;
            foreach ((new MediaMigration($source, $source, $source))->objects() as $object) {
                $count++;
                $bytes += $object['bytes'];
            }
            $this->line(json_encode(['mode' => 'read-only inventory', 'objects' => $count, 'bytes' => $bytes, 'writes' => false], JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }
        if ($execute && ($verify || $reconcile || media_disk_name() !== 's3' || media_disk_name('private') !== 's3')) {
            $this->error('Copy requires both active roles to remain on AWS; choose verification separately.');

            return self::FAILURE;
        }
        if ($reconcile && ($verify || ! Cache::get('media:migration:frozen', false) || ! Cache::get('media:migration:draining', false))) {
            $this->error('Reconciliation requires a drained, frozen window and a separate completed verification pass.');

            return self::FAILURE;
        }
        $publicName = (string) $this->option('public-disk');
        $privateName = (string) $this->option('private-disk');
        if ($publicName === $privateName || in_array('s3', [$publicName, $privateName], true)) {
            $this->error('Separate destination disks are required; the source cannot be a destination.');

            return self::FAILURE;
        }
        $lock = Cache::lock('media:migrate:2594', 7200);
        if (! $lock->get()) {
            $this->error('Another migration run holds the lock.');

            return self::FAILURE;
        }
        $copySetting = config('media.migration_copy', false);
        try {
            config(['media.migration_copy' => true]);
            $migration = new MediaMigration($source, Storage::disk($publicName), Storage::disk($privateName));
            MediaMigration::assertDisks($source, Storage::disk($publicName), Storage::disk($privateName));
            if ($reconcile) {
                $verification = $migration->readJson(MediaMigration::JOURNAL.'verify-state.json');
                if (! ($verification['complete'] ?? false) || ! ($verification['frozen'] ?? false)
                    || ($verification['window'] ?? null) !== Cache::get('media:migration:window')) {
                    throw new \RuntimeException('Complete a fresh verification pass within the frozen window first.');
                }
                $result = $migration->reconcile();
                $result['checked_at'] = now('UTC')->toIso8601String();
                $migration->writeJson(MediaMigration::JOURNAL.'reconciliation.json', $result);
                $this->line(json_encode(['mode' => 'reconcile', 'matched' => true] + $result, JSON_THROW_ON_ERROR));

                return self::SUCCESS;
            }
            $stateKey = MediaMigration::JOURNAL.($verify ? 'verify-state.json' : 'copy-state.json');
            $state = $this->option('reset') ? null : $migration->readJson($stateKey);
            $state ??= ['last_key' => null, 'objects' => 0, 'bytes' => 0, 'complete' => false,
                'frozen' => (bool) Cache::get('media:migration:frozen', false), 'window' => Cache::get('media:migration:window')];
            if (($state['frozen'] ?? false) !== (bool) Cache::get('media:migration:frozen', false)
                || ($state['window'] ?? null) !== Cache::get('media:migration:window')) {
                throw new \RuntimeException('The write-window state changed; use --reset for a fresh pass.');
            }
            $processed = 0;
            $complete = true;
            $batch = [];
            $finishBatch = function (array $objects) use ($migration, $verify, $publicName, $privateName, $lock, $concurrency, &$state, &$processed, $stateKey): void {
                if (count($objects) === 1) {
                    $migration->transfer($objects[0], $verify);
                } else {
                    app(MediaMigrationBatch::class)->run($objects, $publicName, $privateName, $verify, $lock->owner(), concurrency: $concurrency);
                }
                $before = $processed;
                foreach ($objects as $object) {
                    $state['last_key'] = $object['key'];
                    $state['objects']++;
                    $state['bytes'] += $object['bytes'];
                    $processed++;
                }
                $state['complete'] = false;
                $migration->writeJson($stateKey, $state);
                if (intdiv($processed, 50) > intdiv($before, 50)) {
                    $this->line(json_encode(['verified_this_run' => $processed, 'verified_this_pass' => $state['objects']], JSON_THROW_ON_ERROR));
                }
            };
            foreach ($migration->objects($state['last_key']) as $object) {
                if ($processed + count($batch) >= $limit) {
                    $complete = false;
                    break;
                }
                $batch[] = $object;
                if (count($batch) === $batchSize) {
                    $finishBatch($batch);
                    $batch = [];
                }
            }
            if ($batch !== []) {
                $finishBatch($batch);
            }
            $state['complete'] = $complete;
            $state['checked_at'] = now('UTC')->toIso8601String();
            $migration->writeJson($stateKey, $state);
            $this->line(json_encode(['mode' => $verify ? 'verify' : 'copy', 'processed' => $processed, 'objects' => $state['objects'], 'bytes' => $state['bytes'], 'pass_complete' => $complete, 'source_deleted' => false], JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Migration stopped: '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            config(['media.migration_copy' => $copySetting]);
            $lock->release();
        }
    }
}
