<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use App\Http\Controllers\PropertyMediaDownloadController;
use App\Http\Responses\MediaArchiveResponse;
use App\Models\Property;
use App\Models\User;
use App\Support\MediaDownloadArchive;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

$scratch = realpath($argv[1] ?? '');
if ($scratch === false || ! is_dir($scratch) || glob($scratch.'/*') !== []) {
    throw new RuntimeException('Provide an empty, private fixture scratch directory.');
}
$source = $scratch.'/original.bin';
$handle = fopen($source, 'xb');
$block = str_repeat('synthetic-media-', 65536);
for ($i = 0; $i < 256; $i++) {
    fwrite($handle, $block);
}
fclose($handle);
unset($block);
$originalHash = hash_file('sha256', $source);
$root = $scratch.'/downloads';
$open = static fn (string $key): ?array => $key === 'missing' ? null
    : ['size' => filesize($source), 'stream' => fopen($source, 'rb')];
$checks = [];
$assert = static function (bool $ok, string $name) use (&$checks): void {
    if (! $ok) {
        throw new RuntimeException($name);
    }
    $checks[] = $name;
};
$reject = static function (Closure $action, ?int $status = null) use ($assert): void {
    try {
        $action();
    } catch (Throwable $error) {
        $assert($status === null || ($error instanceof HttpException && $error->getStatusCode() === $status), 'Expected safe archive rejection');

        return;
    }
    throw new RuntimeException('Archive unexpectedly accepted');
};

try {
    $authorizationChecks = 0;
    foreach (['Admin', 'Property Lister', 'Social Media Manager', 'Promotor', 'Unknown'] as $role) {
        foreach ([true, false] as $owner) {
            // No boot hooks, database, real users, or application configuration.
            $property = (new ReflectionClass(Property::class))->newInstanceWithoutConstructor();
            $property->setRawAttributes(['property_lister_id' => $owner ? 1 : 2]);
            $user = (new ReflectionClass(User::class))->newInstanceWithoutConstructor();
            $user->setRawAttributes(['id' => 1, 'role' => $role]);
            foreach (array_keys(PropertyMediaDownloadController::CATEGORIES) as $category) {
                $expected = $role !== 'Unknown'
                    && ! ($category === 'photo_shm' && $role === 'Social Media Manager')
                    && ! ($category === 'photo_zona' && $role === 'Promotor' && ! $owner);
                if (PropertyMediaDownloadController::canDownload($property, $category, $user) !== $expected) {
                    throw new RuntimeException('Media authorization changed');
                }
                $authorizationChecks++;
            }
        }
    }
    $startMemory = memory_get_usage(true);
    $archive = new MediaDownloadArchive($root);
    $path = $archive->build(['video-1.mp4' => 'media', 'video-2.mp4' => 'missing'], $open);
    $zip = new ZipArchive;
    $assert($zip->open($path, ZipArchive::CHECKCONS) === true && $zip->numFiles === 1, 'Valid ZIP, missing source skipped');
    $entry = $zip->getStream('video-1.mp4');
    $hash = hash_init('sha256');
    hash_update_stream($hash, $entry);
    fclose($entry);
    $zip->close();
    $assert(hash_final($hash) === $originalHash, 'Large archived file matches original bytes');
    $assert(memory_get_peak_usage(true) - $startMemory < 16 * 1024 * 1024, 'Bounded memory for file larger than PHP memory limit');
    $assert(count(glob(dirname($path).'/*')) === 1, 'Staged source removed before response');

    $busy = new MediaDownloadArchive($root);
    $reject(fn () => $busy->build(['video.mp4' => 'media'], $open), 503);
    $response = new MediaArchiveResponse($archive, $path, 'synthetic.zip');
    $assert($response->headers->get('X-Accel-Buffering') === 'no', 'Proxy does not spool ZIP into RAM-backed temp storage');
    $assert(str_contains((string) $response->headers->get('Cache-Control'), 'no-store'), 'Private no-store ZIP response');
    // Range response proves normal sendContent cleanup without retaining bytes.
    $response->prepare(Request::create('/', 'GET', [], [], [], ['HTTP_RANGE' => 'bytes=0-31']));
    ob_start();
    $response->sendContent();
    ob_end_clean();
    $assert(! file_exists($path) && glob($root.'/archive-*') === [], 'Response removes archive and releases workspace');

    (static function () use ($root, $open): void {
        $unsent = new MediaDownloadArchive($root);
        $path = $unsent->build(['video.mp4' => 'media'], $open);
        $response = new MediaArchiveResponse($unsent, $path, 'unsent.zip');
    })();
    $assert(glob($root.'/archive-*') === [], 'Abandoned response releases its files and lock without waiting for shutdown');

    $reject(fn () => (new MediaDownloadArchive($root))->build(['absent' => 'missing'], $open), 404);
    $reject(fn () => (new MediaDownloadArchive($root))->build(['too-large' => 'media'],
        fn () => ['size' => 1073741825, 'stream' => fopen($source, 'rb')]), 413);
    $reject(fn () => (new MediaDownloadArchive($root))->build(['short' => 'media'],
        fn () => ['size' => filesize($source) + 1, 'stream' => fopen($source, 'rb')]));
    $reject(fn () => (new MediaDownloadArchive($root))->build(['../unsafe' => 'media'], $open));
    $reject(fn () => (new MediaDownloadArchive($root))->build(['failed' => 'media'],
        static fn () => throw new RuntimeException('Synthetic storage failure')));
    $assert(glob($root.'/archive-*') === [], 'Failed builds remove all disposable files');

    // A killed process can leave disk files; next lock owner reclaims only these.
    $orphan = $root.'/archive-'.str_repeat('a', 24);
    mkdir($orphan, 0700);
    file_put_contents($orphan.'/media.zip', 'abandoned fixture');
    file_put_contents($root.'/keep.txt', 'unrelated fixture');
    $next = new MediaDownloadArchive($root);
    $path = $next->build(['video.mp4' => 'media'], $open);
    $assert(! file_exists($orphan) && file_exists($root.'/keep.txt'), 'Reclaims abandoned download workspace only');
    $next->cleanup();
    $next->cleanup();
    $assert(hash_file('sha256', $source) === $originalHash, 'Original media remains unchanged');
    echo json_encode(['media_download_checks' => count($checks), 'authorization_checks' => $authorizationChecks, 'source_bytes' => filesize($source),
        'peak_php_bytes' => memory_get_peak_usage(true), 'original_unchanged' => true,
        'external_requests' => 0], JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    foreach (glob($root.'/*') ?: [] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    if (is_dir($root)) {
        rmdir($root);
    }
    unlink($source);
}
