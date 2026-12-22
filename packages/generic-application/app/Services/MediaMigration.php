<?php

namespace App\Services;

use App\Filesystem\R2Adapter;
use App\Support\MediaStorage;
use Aws\CommandPool;
use Aws\S3\Exception\S3Exception;
use GuzzleHttp\Psr7\StreamWrapper;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Filesystem\FilesystemAdapter;
use RuntimeException;

/** One-way copy and content verification. This service never deletes source objects. */
class MediaMigration
{
    public const JOURNAL = 'migration/property-r2-2594/';

    public function __construct(
        private FilesystemAdapter $source,
        private FilesystemAdapter $public,
        private FilesystemAdapter $private,
        private ?FilesystemAdapter $journal = null,
        private bool $restoringSource = false,
    ) {}

    /** Fail closed on production disk mixups; local fakes are only for regression tests. */
    public static function assertDisks(FilesystemAdapter $source, FilesystemAdapter $public, FilesystemAdapter $private): void
    {
        if (app()->environment('testing') && ! ($source instanceof AwsS3V3Adapter)) {
            return;
        }
        $sourceConfig = $source->getConfig();
        if (! ($source instanceof AwsS3V3Adapter)
            || ($sourceConfig['bucket'] ?? '') !== config('media.migration_source_bucket')
            || MediaStorage::isR2Endpoint((string) ($sourceConfig['endpoint'] ?? ''))) {
            throw new RuntimeException('The legacy AWS source bucket does not match the approved migration.');
        }
        $buckets = [];
        foreach (['public' => $public, 'private' => $private] as $role => $disk) {
            $config = $disk->getConfig();
            if (! ($disk instanceof AwsS3V3Adapter) || ! ($disk->getAdapter() instanceof R2Adapter)
                || ($config['bucket_visibility'] ?? '') !== $role || empty($config['bucket'])
                || ! MediaStorage::isR2Endpoint((string) ($config['endpoint'] ?? ''))
                || ! empty($config['root'])
                || ($role === 'public' && empty($config['url']))) {
                throw new RuntimeException('Migration destinations must be separate, correctly classified, unscoped R2 disks.');
            }
            $identity = strtolower((string) parse_url($config['endpoint'], PHP_URL_HOST)).'/'.$config['bucket'];
            if (in_array($identity, $buckets, true)) {
                throw new RuntimeException('Migration destination buckets must be distinct.');
            }
            $buckets[] = $identity;
        }
    }

    public function objects(?string $after = null): iterable
    {
        if ($this->source instanceof AwsS3V3Adapter) {
            $options = ['Bucket' => $this->source->getConfig()['bucket'], 'MaxKeys' => 1000];
            if ($after !== null && $after !== '') {
                $options['StartAfter'] = $after;
            }
            foreach ($this->source->getClient()->getPaginator('ListObjectsV2', $options) as $page) {
                foreach ($page['Contents'] ?? [] as $row) {
                    if ($this->restoringSource && str_starts_with($row['Key'], self::JOURNAL)) {
                        continue;
                    }
                    yield [
                        'key' => $row['Key'], 'bytes' => (int) $row['Size'],
                        'etag' => (string) $row['ETag'],
                        'modified' => $row['LastModified']->format(DATE_ATOM),
                    ];
                }
            }

            return;
        }

        $keys = $this->source->allFiles();
        sort($keys, SORT_STRING);
        foreach ($keys as $key) {
            if ($this->restoringSource && str_starts_with($key, self::JOURNAL)) {
                continue;
            }
            if ($after !== null && strcmp($key, $after) <= 0) {
                continue;
            }
            yield ['key' => $key, 'bytes' => $this->source->size($key), 'etag' => '', 'modified' => (string) $this->source->lastModified($key)];
        }
    }

    public function transfer(array $object, bool $verifyOnly = false): array
    {
        $key = $object['key'];
        if (in_array(strtolower(pathinfo($key, PATHINFO_EXTENSION)), ['html', 'htm'], true)) {
            throw new RuntimeException('Restricted HTML object requires review before migration.');
        }
        $role = MediaStorage::isPrivateKey($key) ? 'private' : null;
        foreach (config('media.public_prefixes', []) as $prefix) {
            if ($role === null && str_starts_with($key, $prefix)) {
                $role = 'public';
            }
        }
        if ($role === null) {
            throw new RuntimeException('Unclassified source prefix requires review.');
        }
        $target = $role === 'private' ? $this->private : $this->public;
        $receiptKey = self::JOURNAL.($this->restoringSource ? 'rollback-objects/' : 'objects/').hash('sha256', $key).'.json';
        $receipt = $this->readJson($receiptKey);
        $sameSource = $receipt !== null && ($receipt['source'] ?? null) === $object && ($receipt['role'] ?? null) === $role;

        if ($sameSource) {
            [$bytes, $sha, $metadata] = $this->digest($target, $key);
            if ($bytes !== $object['bytes'] || ! hash_equals($receipt['sha256'], $sha)) {
                throw new RuntimeException('Destination differs from its verified receipt; preserved for review.');
            }
            $this->assertMetadata($target, $key, $receipt['metadata'] ?? [], $metadata);

            return $receipt + ['reused' => true];
        }
        if ($verifyOnly) {
            throw new RuntimeException('Missing or stale verification receipt; copy/reconcile before cutover.');
        }

        $temp = tmpfile();
        if (! is_resource($temp)) {
            throw new RuntimeException('Cannot open bounded temporary migration file.');
        }
        $stream = null;
        try {
            $metadata = [];
            if ($this->source instanceof AwsS3V3Adapter) {
                $request = ['Bucket' => $this->source->getConfig()['bucket'], 'Key' => $key, 'IfMatch' => $object['etag']];
                $result = $this->source->getClient()->getObject($request);
                $stream = $result['Body']->detach();
                foreach (['ContentType', 'CacheControl', 'ContentDisposition', 'ContentEncoding', 'ContentLanguage', 'Metadata'] as $field) {
                    if (isset($result[$field])) {
                        $metadata[$field] = $result[$field];
                    }
                }
            } else {
                $stream = $this->source->readStream($key);
            }
            if (! is_resource($stream)) {
                throw new RuntimeException('Source could not be read.');
            }
            $hash = hash_init('sha256');
            $bytes = 0;
            while (! feof($stream)) {
                $chunk = fread($stream, 1024 * 1024);
                if ($chunk === false || ($chunk === '' && ! feof($stream))) {
                    throw new RuntimeException('Source stream stopped before completion.');
                }
                $bytes += strlen($chunk);
                hash_update($hash, $chunk);
                if (fwrite($temp, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException('Temporary storage write failed.');
                }
            }
            $sha = hash_final($hash);
            if ($bytes !== $object['bytes']) {
                throw new RuntimeException('Source size changed during copying.');
            }
            if ($target->exists($key)) {
                [$existingBytes, $existingSha, $existingMetadata] = $this->digest($target, $key);
                if ($existingBytes === $bytes && hash_equals($sha, $existingSha)) {
                    $this->assertMetadata($target, $key, $metadata, $existingMetadata);

                    return $this->record($receiptKey, $object, $role, $sha, $metadata) + ['reused' => true];
                }
                $previous = $this->restoringSource
                    ? $this->readJson(self::JOURNAL.'objects/'.hash('sha256', $key).'.json')
                    : $receipt;
                if ($previous === null || ($previous['role'] ?? null) !== $role || ! hash_equals($previous['sha256'] ?? '', $existingSha)) {
                    throw new RuntimeException('Unrecognized destination content; overwrite refused.');
                }
            }
            rewind($temp);
            if (! $target->put($key, $temp, $metadata + ['visibility' => $role])) {
                throw new RuntimeException('Destination upload failed; no receipt recorded.');
            }
            [$destinationBytes, $destinationSha, $destinationMetadata] = $this->digest($target, $key);
            if ($destinationBytes !== $bytes || ! hash_equals($sha, $destinationSha)) {
                throw new RuntimeException('Destination checksum verification failed.');
            }
            $this->assertMetadata($target, $key, $metadata, $destinationMetadata);

            return $this->record($receiptKey, $object, $role, $sha, $metadata) + ['reused' => false];
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            if (is_resource($temp)) {
                fclose($temp);
            }
        }
    }

    public function readJson(string $key): ?array
    {
        $journal = $this->journal ?? $this->private;
        if ($journal instanceof AwsS3V3Adapter) {
            try {
                $result = $journal->getClient()->getObject(['Bucket' => $journal->getConfig()['bucket'], 'Key' => $key]);

                return json_decode((string) $result['Body'], true, flags: JSON_THROW_ON_ERROR);
            } catch (S3Exception $exception) {
                if ($exception->getStatusCode() === 404 && $exception->getAwsErrorCode() !== 'NoSuchBucket') {
                    return null;
                }
                throw $exception;
            }
        }
        if (! $journal->exists($key)) {
            return null;
        }
        $data = $journal->get($key);
        if (! is_string($data)) {
            throw new RuntimeException('Migration journal could not be read.');
        }

        return json_decode($data, true, flags: JSON_THROW_ON_ERROR);
    }

    public function writeJson(string $key, array $data): void
    {
        if (! ($this->journal ?? $this->private)->put($key, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), [
            'visibility' => 'private', 'ContentType' => 'application/json', 'CacheControl' => 'private, no-store',
        ])) {
            throw new RuntimeException('Migration journal write failed.');
        }
    }

    private function record(string $key, array $object, string $role, string $sha, array $metadata): array
    {
        $receipt = ['source' => $object, 'role' => $role, 'sha256' => $sha, 'metadata' => $metadata, 'verified_at' => now('UTC')->toIso8601String()];
        $this->writeJson($key, $receipt);

        return $receipt;
    }

    /** Compare exact key sets and roles, including source removals during copying. No deletes. */
    public function reconcile(): array
    {
        $expected = [];
        $hash = hash_init('sha256');
        $bytes = 0;
        $batch = [];
        $consume = function (array $objects) use (&$expected, $hash, &$bytes): void {
            $receipts = $this->receipts($objects);
            foreach ($objects as $object) {
                $receipt = $receipts[$object['key']] ?? null;
                if (($receipt['source'] ?? null) !== $object) {
                    throw new RuntimeException('A current source object lacks a matching verified receipt.');
                }
                $expected[$object['key']] = $receipt['role'];
                hash_update($hash, json_encode($object, JSON_THROW_ON_ERROR)."\n");
                $bytes += $object['bytes'];
            }
        };
        foreach ($this->objects() as $object) {
            $batch[] = $object;
            if (count($batch) === 100) {
                $consume($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            $consume($batch);
        }
        $seen = [];
        foreach (['public' => $this->public, 'private' => $this->private] as $role => $disk) {
            $listing = new self($disk, $disk, $disk, restoringSource: $role === 'private');
            foreach ($listing->objects() as $object) {
                $key = $object['key'];
                if (($expected[$key] ?? null) !== $role || isset($seen[$key])) {
                    throw new RuntimeException('Destination contains an extra, removed, or incorrectly classified object; review required.');
                }
                $seen[$key] = true;
            }
        }
        if (count($seen) !== count($expected)) {
            throw new RuntimeException('Destination is missing required source objects.');
        }

        return ['objects' => count($expected), 'bytes' => $bytes, 'source_fingerprint' => hash_final($hash)];
    }

    /** Fetch small receipt documents concurrently; preserve exact object-key indexes. */
    private function receipts(array $objects): array
    {
        $journal = $this->journal ?? $this->private;
        $receipts = [];
        if (! $journal instanceof AwsS3V3Adapter) {
            foreach ($objects as $object) {
                $receipts[$object['key']] = $this->readJson(self::JOURNAL.'objects/'.hash('sha256', $object['key']).'.json');
            }

            return $receipts;
        }
        $client = $journal->getClient();
        $commands = (function () use ($objects, $client, $journal) {
            foreach ($objects as $object) {
                yield $object['key'] => $client->getCommand('GetObject', [
                    'Bucket' => $journal->getConfig()['bucket'],
                    'Key' => self::JOURNAL.'objects/'.hash('sha256', $object['key']).'.json',
                ]);
            }
        })();
        $failure = null;
        (new CommandPool($client, $commands, [
            'concurrency' => 8,
            'preserve_iterator_keys' => true,
            'fulfilled' => function ($result, $key) use (&$receipts): void {
                $receipts[$key] = json_decode((string) $result['Body'], true, flags: JSON_THROW_ON_ERROR);
            },
            'rejected' => function ($reason) use (&$failure): void {
                $failure = $reason;
            },
        ]))->promise()->wait();
        if ($failure !== null) {
            throw $failure;
        }

        return $receipts;
    }

    private function assertMetadata(FilesystemAdapter $disk, string $key, array $expected, ?array $actual = null): void
    {
        if (! ($disk instanceof AwsS3V3Adapter) || $expected === []) {
            return;
        }
        $actual ??= $disk->getClient()->headObject(['Bucket' => $disk->getConfig()['bucket'], 'Key' => $key]);
        foreach ($expected as $field => $value) {
            $found = $actual[$field] ?? null;
            if (is_array($value) && is_array($found)) {
                ksort($value);
                ksort($found);
            }
            if ($found !== $value) {
                throw new RuntimeException('Destination HTTP metadata differs from the original.');
            }
        }
    }

    private function digest(FilesystemAdapter $disk, string $key): array
    {
        $metadata = null;
        if ($disk instanceof AwsS3V3Adapter) {
            $result = $disk->getClient()->getObject([
                'Bucket' => $disk->getConfig()['bucket'], 'Key' => $key, '@http' => ['stream' => true],
            ]);
            $stream = StreamWrapper::getResource($result['Body']);
            $metadata = [];
            foreach (['ContentType', 'CacheControl', 'ContentDisposition', 'ContentEncoding', 'ContentLanguage', 'Metadata'] as $field) {
                if (isset($result[$field])) {
                    $metadata[$field] = $result[$field];
                }
            }
        } else {
            $stream = $disk->readStream($key);
        }
        if (! is_resource($stream)) {
            throw new RuntimeException('Destination could not be verified.');
        }
        try {
            $hash = hash_init('sha256');
            $bytes = hash_update_stream($hash, $stream);

            return [$bytes, hash_final($hash), $metadata];
        } finally {
            fclose($stream);
        }
    }
}
