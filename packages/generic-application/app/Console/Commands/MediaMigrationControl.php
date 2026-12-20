<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MediaMigrationControl extends Command
{
    protected $signature = 'media:migration-control {action=status : status, pause, freeze, or resume}';

    protected $description = 'Inspect or control the short media-write and queue drain window';

    public function handle(): int
    {
        $action = $this->argument('action');
        $cacheDriver = config('cache.stores.'.config('cache.default').'.driver');
        if ($action !== 'status' && ! app()->environment('testing')
            && ! in_array($cacheDriver, ['database', 'redis', 'memcached', 'dynamodb'], true)) {
            $this->error('A shared persistent cache is required to pause every web and worker instance.');

            return self::FAILURE;
        }
        $connection = (string) config('queue.default');
        $queue = config('queue.connections.'.$connection, []);
        $reserved = ($queue['driver'] ?? '') === 'database'
            ? DB::connection($queue['connection'] ?? null)->table($queue['table'] ?? 'jobs')->whereNotNull('reserved_at')->count()
            : null;
        if ($action === 'pause') {
            if (! Cache::get('media:migration:draining', false)) {
                Cache::forever('media:migration:window', (string) Str::uuid());
            }
            Cache::forever('media:migration:draining', true);
        } elseif ($action === 'freeze') {
            if (! Cache::get('media:migration:draining', false) || $reserved !== 0) {
                $this->error('Pause and verify all database-queue reservations have drained before freezing. Unsupported queue drivers need a separate drain check.');

                return self::FAILURE;
            }
            Cache::forever('media:migration:frozen', true);
        } elseif ($action === 'resume') {
            Cache::forget('media:migration:frozen');
            Cache::forget('media:migration:draining');
            Cache::forget('media:migration:window');
        } elseif ($action !== 'status') {
            $this->error('Unknown action.');

            return self::FAILURE;
        }
        $this->line(json_encode([
            'action' => $action,
            'queue' => $connection,
            'cache_driver' => $cacheDriver,
            'reserved_jobs' => $reserved,
            'draining' => (bool) Cache::get('media:migration:draining', false),
            'frozen' => (bool) Cache::get('media:migration:frozen', false),
            'environment_pause' => (bool) config('media.writes_paused', false),
        ], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
