<?php

declare(strict_types=1);

/** Verify the source tree before any synthetic runtime is generated. */
function verifyPublicSource(string $root): array
{
    if (realpath($root) !== $root || is_link($root)) throw new RuntimeException('Direct source directory required');
    $scope = json_decode(file_get_contents($root.'/BUILD_SCOPE.json'), true, 64, JSON_THROW_ON_ERROR);
    $full = ($scope['schema'] ?? null) === 2 && ($scope['full_application'] ?? null) === true
        && ($scope['publication_scope'] ?? null) === 'full_application_code_with_private_operational_data';
    $slice = ($scope['full_application'] ?? null) === false
        && ($scope['publication_scope'] ?? null) === 'generic_synthetic_slice_only';
    if ((! $full && ! $slice) || ($scope['production_ready'] ?? null) !== false
        || ($scope['private_runtime_publication_allowed'] ?? null) !== false
        || ($scope['generic_source_license'] ?? null) !== 'MIT') throw new RuntimeException('Unreviewed source profile');
    if ($full && (($scope['publication_allowed'] ?? null) !== true || ($scope['candidate_only'] ?? null) !== false)) {
        throw new RuntimeException('Unpublished full-code candidate is not the public source profile');
    }
    $deny = ['.env', '.git/', 'runtime/', 'database/data/', 'resources/recurring-issues/',
        'app/RuntimeConfig/Generated/', 'public/products/', 'public/adminer.php', 'ops/', 'deploy/',
        '.github/data/', '.github/workflows/'];
    if ($slice) $deny = array_merge($deny, ['app/PrivateRuntime/', 'app/Filesystem/', 'database/migrations/',
        'resources/issue-operations/', 'app/Services/RecurringIssues/', 'app/Services/IssueOperations/',
        'app/Services/FbMarketplace', '.github/']);
    $seen = ['BUILD_SCOPE.json' => true];
    foreach ($scope['files'] ?? [] as $row) {
        $name = $row['path'] ?? null;
        if (! is_string($name) || ! preg_match('~\A[A-Za-z0-9_./@+-]+\z~D', $name)
            || str_starts_with($name, '/') || array_intersect(explode('/', $name), ['..', '.git', 'vendor', 'node_modules', 'storage'])
            || isset($seen[$name]) || ! preg_match('/\A[a-f0-9]{64}\z/D', $row['sha256'] ?? '')) {
            throw new RuntimeException('Invalid reviewed source inventory');
        }
        foreach ($deny as $prefix) if (str_starts_with($name, $prefix)) throw new RuntimeException('Private source boundary violated');
        $path = $root.'/'.$name;
        if (! is_file($path) || is_link($path) || realpath($path) !== $path
            || hash_file('sha256', $path) !== $row['sha256']) throw new RuntimeException('Reviewed source changed: '.$name);
        $seen[$name] = true;
    }
    if (count($seen) < ($full ? 900 : 10)) throw new RuntimeException('Incomplete source inventory');
    if ($full) {
        foreach (['artisan', 'bootstrap/app.php', 'routes/web.php', 'routes/api.php', 'routes/console.php',
            'app/Models/Property.php', 'app/Models/Auction.php', 'build/runtime/data-traits.schema.json',
            'build/runtime/generate_runtime_data.php'] as $required) {
            if (! isset($seen[$required])) throw new RuntimeException('Missing full application capability');
        }
        foreach (['data_traits_schema_sha256' => 'build/runtime/data-traits.schema.json',
            'data_compiler_sha256' => 'build/runtime/generate_runtime_data.php'] as $key => $name) {
            if (($scope[$key] ?? null) !== hash_file('sha256', $root.'/'.$name)) throw new RuntimeException('Data compiler boundary changed');
        }
    }
    foreach (['PRIVATE_RUNTIME_SCOPE.json', 'runtime', 'app/RuntimeConfig/Generated', '.env', '.env.production', 'storage'] as $name) {
        if (file_exists($root.'/'.$name) || is_link($root.'/'.$name)) throw new RuntimeException('Operating input is not public source');
    }
    $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($walk as $file) {
        $name = substr($file->getPathname(), strlen($root) + 1);
        // Dependencies are installed from locks after source verification. They
        // are never treated as inventoried first-party application source.
        if (str_starts_with($name, 'vendor/') || str_starts_with($name, 'node_modules/')) continue;
        if ($file->isLink() || ! $file->isFile() || ! isset($seen[$name])) throw new RuntimeException('Unmanifested source payload: '.$name);
    }

    return ['verified_source_files' => count($seen) - 1, 'generic_license' => 'MIT',
        'private_runtime_included' => false, 'full_application' => $full, 'deployment_allowed' => false];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    echo json_encode(verifyPublicSource(dirname(__DIR__)), JSON_THROW_ON_ERROR).PHP_EOL;
}
