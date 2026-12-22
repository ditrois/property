<?php

namespace App\Filesystem;

use App\PrivateRuntime\Catalogue\OperationalMediaDisks;
use App\Support\MediaStorage;
use Aws\CommandInterface;
use Aws\Middleware;
use Aws\S3\S3Client;
use Illuminate\Filesystem\AwsS3V3Adapter;
use League\Flysystem\Filesystem;

class R2Filesystem
{
    public static function make(array $config): AwsS3V3Adapter
    {
        $config += ['version' => 'latest', 'region' => 'auto'];
        if (! empty($config['key']) && ! empty($config['secret'])) {
            $config['credentials'] = ['key' => $config['key'], 'secret' => $config['secret']];
            if (! empty($config['token'])) {
                $config['credentials']['token'] = $config['token'];
            }
        }
        $client = new S3Client($config);
        OperationalMediaDisks::guardWrites($client);
        // Flysystem's upload/multipart/copy helpers add ACL even without an
        // explicit visibility option. Remove it before validation and signing.
        $client->getHandlerList()->appendInit(Middleware::mapCommand(function (CommandInterface $command) use ($config) {
            foreach (['ACL', 'GrantFullControl', 'GrantRead', 'GrantReadACP', 'GrantWrite', 'GrantWriteACP'] as $option) {
                unset($command[$option]);
            }
            if (($config['bucket_visibility'] ?? 'private') === 'public'
                && in_array($command->getName(), ['PutObject', 'CopyObject', 'CreateMultipartUpload'], true)
                && MediaStorage::isPrivateKey((string) ($command['Key'] ?? ''))) {
                throw new \LogicException('Private media cannot be written into the public bucket.');
            }

            return $command;
        }), 'property-r2-bucket-visibility');

        $adapter = new R2Adapter($client, $config);

        return new AwsS3V3Adapter(new Filesystem($adapter, $config), $adapter, $config, $client);
    }
}
