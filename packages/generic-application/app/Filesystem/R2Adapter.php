<?php

namespace App\Filesystem;

use Aws\S3\S3ClientInterface;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use League\Flysystem\FileAttributes;
use League\Flysystem\UnableToSetVisibility;

/** R2 access is a bucket property. GetObjectAcl/PutObjectAcl are unsupported. */
class R2Adapter extends AwsS3V3Adapter
{
    private string $bucketVisibility;

    // Livewire's direct-upload signer reads these through its Invader helper.
    // The upstream adapter declares them private, inaccessible from a subclass.
    protected string $bucket;

    public function __construct(protected S3ClientInterface $client, array $config)
    {
        $this->bucketVisibility = $config['bucket_visibility'] ?? 'private';
        $this->bucket = $config['bucket'];
        parent::__construct(
            $client, $config['bucket'], $config['root'] ?? '',
            null, null, $config['options'] ?? [], $config['stream_reads'] ?? false,
        );
    }

    public function visibility(string $path): FileAttributes
    {
        return new FileAttributes($path, null, $this->bucketVisibility);
    }

    public function setVisibility(string $path, string $visibility): void
    {
        if ($visibility !== $this->bucketVisibility) {
            throw UnableToSetVisibility::atLocation($path, 'Use the bucket with the required visibility.');
        }
    }
}
