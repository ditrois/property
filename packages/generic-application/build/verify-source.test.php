<?php

declare(strict_types=1);

require __DIR__.'/verify-source.php';
$root = sys_get_temp_dir().'/property-public-source-test.'.bin2hex(random_bytes(8));
mkdir($root, 0700);
$root = realpath($root);
$passed = 0;
function sourceRejected(Closure $check): void {
    global $passed;
    try { $check(); } catch (RuntimeException) { $passed++; return; }
    throw new RuntimeException('Unreviewed source unexpectedly accepted');
}
function writeScope(string $root, array $scope): void { file_put_contents($root.'/BUILD_SCOPE.json', json_encode($scope, JSON_THROW_ON_ERROR)); }
try {
    $required = ['artisan', 'bootstrap/app.php', 'routes/web.php', 'routes/api.php', 'routes/console.php',
        'app/Models/Property.php', 'app/Models/Auction.php', 'build/runtime/data-traits.schema.json',
        'build/runtime/generate_runtime_data.php'];
    for ($i = 0; $i < 900; $i++) $required[] = 'generic/example-'.$i.'.txt';
    $rows = [];
    foreach ($required as $name) {
        if (! is_dir(dirname($root.'/'.$name))) mkdir(dirname($root.'/'.$name), 0700, true);
        file_put_contents($root.'/'.$name, 'synthetic source only');
        $rows[] = ['path' => $name, 'sha256' => hash_file('sha256', $root.'/'.$name)];
    }
    $scope = ['schema' => 2, 'full_application' => true, 'publication_scope' => 'full_application_code_with_private_operational_data',
        'publication_allowed' => true, 'candidate_only' => false, 'production_ready' => false,
        'private_runtime_publication_allowed' => false, 'generic_source_license' => 'MIT', 'files' => $rows,
        'data_traits_schema_sha256' => hash_file('sha256', $root.'/build/runtime/data-traits.schema.json'),
        'data_compiler_sha256' => hash_file('sha256', $root.'/build/runtime/generate_runtime_data.php')];
    writeScope($root, $scope);
    if (! verifyPublicSource($root)['full_application']) throw new RuntimeException('Positive fixture failed');
    $passed++;
    foreach (['full_application' => false, 'publication_allowed' => false, 'candidate_only' => true,
        'production_ready' => true, 'private_runtime_publication_allowed' => true,
        'generic_source_license' => 'unreviewed', 'data_compiler_sha256' => str_repeat('0', 64)] as $key => $value) {
        $bad = $scope;$bad[$key] = $value;writeScope($root, $bad);
        sourceRejected(fn () => verifyPublicSource($root));
    }
    foreach (['../outside', '/absolute', '.env', 'runtime/config/operator.json', '.github/data/tasks.json',
        'resources/recurring-issues/private.json', 'app/RuntimeConfig/Generated/C_deadbeef.php', '.github/workflows/write.yml'] as $name) {
        $bad = $scope;$bad['files'][] = ['path' => $name, 'sha256' => str_repeat('0', 64)];writeScope($root, $bad);
        sourceRejected(fn () => verifyPublicSource($root));
    }
    $bad = $scope;$bad['files'][] = $rows[0];writeScope($root, $bad);sourceRejected(fn () => verifyPublicSource($root));
    writeScope($root, $scope);
    file_put_contents($root.'/unexpected-private.txt', 'must reject');
    sourceRejected(fn () => verifyPublicSource($root));unlink($root.'/unexpected-private.txt');
    file_put_contents($root.'/artisan', 'tampered');sourceRejected(fn () => verifyPublicSource($root));
    file_put_contents($root.'/artisan', 'synthetic source only');
    symlink($root.'/artisan', $root.'/unreviewed-link');sourceRejected(fn () => verifyPublicSource($root));unlink($root.'/unreviewed-link');
    foreach (['.env', 'PRIVATE_RUNTIME_SCOPE.json'] as $name) {
        file_put_contents($root.'/'.$name, 'private trap');sourceRejected(fn () => verifyPublicSource($root));unlink($root.'/'.$name);
    }
    if (verifyPublicSource($root)['verified_source_files'] !== count($rows)) throw new RuntimeException('Restored fixture differs');
    $passed++;
    echo json_encode(['passed' => $passed, 'failed' => 0, 'application_executed' => false], JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) { $item->isDir() && ! $item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname()); }
    rmdir($root);
}
