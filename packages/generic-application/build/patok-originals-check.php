<?php

declare(strict_types=1);

use App\Services\OtherProducts\PatokOriginalMedia;
use App\Services\PropertyVideoBuilder;

function base_path(string $path): string
{
    return $GLOBALS['patokState'].'/'.$path;
}

$patokState = realpath($argv[1] ?? '');
if (PHP_SAPI !== 'cli' || $patokState === false || scandir($patokState) !== ['.', '..']) {
    throw new RuntimeException('Empty isolated Patok fixture directory required');
}

require __DIR__.'/../app/Services/OtherProducts/PatokOriginalMedia.php';
require __DIR__.'/../app/Services/PropertyVideoBuilder.php';

$media = new PatokOriginalMedia;
$same = static function (mixed $actual, mixed $expected): void {
    if ($actual !== $expected) {
        throw new RuntimeException('Patok fixture did not return the expected value');
    }
};
$rejected = static function (callable $call): void {
    try {
        $call();
    } catch (RuntimeException|JsonException) {
        return;
    }
    throw new RuntimeException('Invalid Patok archive was accepted');
};
$same($media->sources(), null);
$folder = base_path('.github/data/patok-originals');
mkdir($folder, 0700, true);
$manifest = ['schema' => 1, 'assets' => []];
$originals = [];
foreach (['a.jpg', 'b.jpg', 'c.jpg', 'd.jpg', 'clip (1).mov'] as $name) {
    $bytes = 'Synthetic fixture payload: '.$name;
    $digest = hash('sha256', $bytes);
    $manifest['assets'][$name] = ['sha256' => $digest, 'bytes' => strlen($bytes)];
    $originals[$digest] = $bytes;
    file_put_contents($folder.'/'.$digest.'.json', json_encode(['base64' => base64_encode($bytes)], JSON_THROW_ON_ERROR));
}
file_put_contents($folder.'/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
$sources = $media->sources();
$same([count($sources['images']), count($sources['videos'])], [4, 1]);
foreach ([...$sources['images'], ...$sources['videos']] as $reference) {
    $same($media->bytes($reference), $originals[substr($reference, strlen(PatokOriginalMedia::PREFIX))]);
}
$builder = (new ReflectionClass(PropertyVideoBuilder::class))->newInstanceWithoutConstructor();
$resolver = new ReflectionMethod(PropertyVideoBuilder::class, 'fetchMediaBytes');
$rejected(fn () => $resolver->invoke($builder, $sources['images'][0], 'Photo'));
$rejected(fn () => $media->bytes('patok-original:../../manifest'));
$rejected(fn () => $media->bytes('patok-original:'.str_repeat('a', 64)));
$file = $folder.'/'.substr($sources['videos'][0], strlen(PatokOriginalMedia::PREFIX)).'.json';
unlink($file);
$rejected(fn () => $media->bytes($sources['videos'][0]));
symlink($folder.'/manifest.json', $file);
$rejected(fn () => $media->bytes($sources['videos'][0]));
unlink($file);
file_put_contents($file, json_encode(['base64' => base64_encode('tampered')], JSON_THROW_ON_ERROR));
$rejected(fn () => $media->bytes($sources['videos'][0]));
unset($manifest['assets']['d.jpg']);
file_put_contents($folder.'/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
$rejected(fn () => $media->sources());

echo "14 synthetic Patok checks passed; no network, generation, or posting\n";
