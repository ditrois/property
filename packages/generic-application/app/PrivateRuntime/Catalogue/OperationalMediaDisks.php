<?php

declare(strict_types=1);

namespace App\PrivateRuntime\Catalogue;

use App\Contracts\MediaDiskPreparation;
use App\Support\MediaStorage;
use Aws\CommandInterface;
use Aws\Middleware;
use Aws\S3\S3ClientInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use LogicException;

final class OperationalMediaDisks implements MediaDiskPreparation
{
    private static ?\WeakMap $guardedClients = null;

    public static function guardWrites(S3ClientInterface $client): void
    {
        self::$guardedClients ??= new \WeakMap;
        if (isset(self::$guardedClients[$client])) {
            return;
        }
        $client->getHandlerList()->appendInit(Middleware::mapCommand(function (CommandInterface $command) {
            if (in_array($command->getName(), ['PutObject', 'CopyObject', 'DeleteObject', 'DeleteObjects', 'PutObjectAcl', 'CreateMultipartUpload', 'UploadPart', 'CompleteMultipartUpload'], true)
                && ! config('media.migration_copy', false)
                && (config('media.writes_paused', false) || Cache::get('media:migration:frozen', false))) {
                throw new \RuntimeException('Media writes are paused for the storage migration.');
            }

            return $command;
        }), 'property-media-migration-pause');
        self::$guardedClients[$client] = true;
    }

    public function prepare(): void
    {
        // Cloud must mark the first attached bucket as default. Pin the actual
        // application default independently so named R2 disks remain opt-in.
        $default = config('media.default_disk');
        if (is_string($default) && $default !== '') {
            if (! config('filesystems.disks.'.$default)) {
                throw new LogicException('The pinned application filesystem disk is not configured.');
            }
            config(['filesystems.default' => $default]);
        }
        $names = [
            'r2_public' => 'public',
            'r2_private' => 'private',
        ];
        foreach (['public', 'private'] as $role) {
            $name = (string) config('media.'.$role.'_disk', 's3');
            $settings = config('filesystems.disks.'.$name, []);
            if (MediaStorage::isR2Endpoint((string) ($settings['endpoint'] ?? ''))) {
                if (isset($names[$name]) && $names[$name] !== $role) {
                    throw new LogicException('Public and private R2 media require separate disks.');
                }
                $names[$name] = $role;
            }
        }
        $buckets = [];
        foreach ($names as $name => $role) {
            $settings = config('filesystems.disks.'.$name, []);
            if (($settings['native_r2'] ?? false)
                && in_array($name, [config('media.public_disk'), config('media.private_disk')], true)) {
                $endpoint = parse_url((string) ($settings['endpoint'] ?? ''));
                if (! MediaStorage::isR2Endpoint((string) ($settings['endpoint'] ?? ''))
                    || ! is_array($endpoint) || ($endpoint['scheme'] ?? '') !== 'https'
                    || isset($endpoint['user']) || isset($endpoint['pass']) || isset($endpoint['query']) || isset($endpoint['fragment'])
                    || ! in_array($endpoint['path'] ?? '', ['', '/'], true)
                    || empty($settings['bucket']) || empty($settings['key']) || empty($settings['secret'])) {
                    throw new LogicException('The selected native R2 media disk requires an HTTPS R2 endpoint, bucket and dedicated credentials.');
                }
                if ($role === 'public') {
                    $url = parse_url((string) ($settings['url'] ?? ''));
                    if (! is_array($url) || ($url['scheme'] ?? '') !== 'https' || empty($url['host'])
                        || MediaStorage::isR2Endpoint((string) $settings['url'])
                        || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])) {
                        throw new LogicException('Native R2 public media require an HTTPS public URL without credentials or query parameters.');
                    }
                }
            }
            if (! MediaStorage::isR2Endpoint((string) ($settings['endpoint'] ?? '')) || empty($settings['bucket'])
                || ! in_array($settings['driver'] ?? '', ['s3', 'property-r2'], true)) {
                continue;
            }
            $identity = $settings['endpoint'].'/'.$settings['bucket'];
            if (isset($buckets[$identity]) && $buckets[$identity] !== $role) {
                throw new LogicException('Public and private media cannot share an R2 bucket.');
            }
            $buckets[$identity] = $role;
            if (! isset($settings['bucket_visibility'])) {
                Storage::forgetDisk($name);
            }
            config([
                'filesystems.disks.'.$name.'.driver' => 's3',
                'filesystems.disks.'.$name.'.bucket_visibility' => $role,
            ]);
        }
    }
}
