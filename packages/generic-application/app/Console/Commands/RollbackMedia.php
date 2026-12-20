<?php

namespace App\Console\Commands;

use App\Services\MediaMigration;
use App\Services\MediaMigrationBatch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RollbackMedia extends Command
{
    protected $signature = 'media:rollback {--execute : Copy verified current R2 media back to AWS}
        {--reset : Start another reconciliation pass} {--limit=500} {--concurrency=1}';

    protected $description = 'Reconcile post-cutover media back to AWS without deleting either copy';

    public function handle(): int
    {
        if (! $this->option('execute')) {
            $this->info('Read-only: no rollback performed. Pause and drain media, freeze writes, then use --execute.');

            return self::SUCCESS;
        }
        if (! Cache::get('media:migration:frozen', false) || ! Cache::get('media:migration:draining', false)) {
            $this->error('Rollback requires a drained and frozen media-write window.');

            return self::FAILURE;
        }
        $lock = Cache::lock('media:migrate:2594', 7200);
        if (! $lock->get()) {
            $this->error('Another migration operation holds the lock.');

            return self::FAILURE;
        }
        $previous = config('media.migration_copy', false);
        try {
            config(['media.migration_copy' => true]);
            $journal = Storage::disk('r2_private');
            $aws = Storage::disk('s3');
            MediaMigration::assertDisks($aws, Storage::disk('r2_public'), $journal);
            $sources = ['r2_public', 'r2_private'];
            $stateKey = MediaMigration::JOURNAL.'rollback-state.json';
            $first = new MediaMigration(Storage::disk('r2_public'), $aws, $aws, $journal, true);
            $state = $this->option('reset') ? null : $first->readJson($stateKey);
            $state ??= ['role_index' => 0, 'last_key' => null, 'objects' => 0, 'bytes' => 0, 'complete' => false];
            $processed = 0;
            $limit = max(1, min(2000, (int) $this->option('limit')));
            $concurrency = max(1, min(8, (int) $this->option('concurrency')));
            $batchSize = $concurrency === 1 ? 1 : $concurrency * MediaMigrationBatch::OBJECTS_PER_WORKER;
            while ($state['role_index'] < count($sources)) {
                $migration = new MediaMigration(Storage::disk($sources[$state['role_index']]), $aws, $aws, $journal, true);
                $sourceName = $sources[$state['role_index']];
                $batch = [];
                $finishBatch = function (array $objects) use ($migration, $sourceName, $lock, $concurrency, &$state, &$processed, $stateKey): void {
                    if (count($objects) === 1) {
                        $migration->transfer($objects[0]);
                    } else {
                        app(MediaMigrationBatch::class)->run($objects, 'r2_public', 'r2_private', false, $lock->owner(), $sourceName, $concurrency);
                    }
                    foreach ($objects as $object) {
                        $state['last_key'] = $object['key'];
                        $state['objects']++;
                        $state['bytes'] += $object['bytes'];
                        $processed++;
                    }
                    $state['complete'] = false;
                    $migration->writeJson($stateKey, $state);
                };
                foreach ($migration->objects($state['last_key']) as $object) {
                    if ($processed + count($batch) >= $limit) {
                        if ($batch !== []) {
                            $finishBatch($batch);
                        }
                        $state['complete'] = false;
                        $migration->writeJson($stateKey, $state);
                        $this->line(json_encode(['objects' => $state['objects'], 'pass_complete' => false], JSON_THROW_ON_ERROR));

                        return self::SUCCESS;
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
                $state['role_index']++;
                $state['last_key'] = null;
                $migration->writeJson($stateKey, $state);
            }
            $state['complete'] = true;
            $state['verified_at'] = now('UTC')->toIso8601String();
            $first->writeJson($stateKey, $state);
            $this->line(json_encode(['objects' => $state['objects'], 'bytes' => $state['bytes'], 'pass_complete' => true, 'source_deleted' => false], JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Rollback reconciliation stopped: '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            config(['media.migration_copy' => $previous]);
            $lock->release();
        }
    }
}
