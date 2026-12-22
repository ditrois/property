<?php

declare(strict_types=1);

// Run only in a disposable CI assembly, before it is mounted read-only.
if (PHP_SAPI !== 'cli' || count($argv) !== 2 || $argv[1] !== '--ci-assembly') throw new RuntimeException('Explicit CI assembly required');
$root = dirname(__DIR__);
if (! str_starts_with(basename($root), 'property-public-ci.') || file_exists($root.'/.git') || is_link($root)) {
    throw new RuntimeException('Disposable non-Git assembly required');
}
require __DIR__.'/verify-source.php';
verifyPublicSource($root);
require __DIR__.'/prepare-synthetic-runtime.php';
require __DIR__.'/runtime/generate_runtime_data.php';
$synthetic = syntheticRuntimeData($root);
$files = runtimeDataTraits($synthetic['schema'], $synthetic['configuration']);
$files['runtime/config/operator.json'] = json_encode($synthetic['configuration'], JSON_THROW_ON_ERROR);
foreach ($files as $name => $bytes) {
    $target = $root.'/'.$name;
    if (file_exists($target) || is_link($target)) throw new RuntimeException('Synthetic destination already exists');
    if (! is_dir(dirname($target)) && ! mkdir(dirname($target), 0700, true)) throw new RuntimeException('Synthetic destination unavailable');
    $handle = fopen($target, 'xb');
    if ($handle === false || fwrite($handle, $bytes) !== strlen($bytes)) throw new RuntimeException('Synthetic write failed');
    fclose($handle);
}
echo json_encode($synthetic['proof'], JSON_THROW_ON_ERROR).PHP_EOL;
