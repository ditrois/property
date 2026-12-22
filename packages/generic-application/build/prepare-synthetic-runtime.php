<?php

declare(strict_types=1);

/** Public-code-only demo data preparation; never load an operator document. */
function syntheticRuntimeData(string $source): array
{
    $root = realpath($source);
    if ($root === false || $root !== $source || is_link($source)) throw new RuntimeException('Direct public module required');
    $scope = json_decode(file_get_contents($root.'/BUILD_SCOPE.json'), true, 64, JSON_THROW_ON_ERROR);
    if (($scope['schema'] ?? null) !== 2 || ($scope['full_application'] ?? null) !== true
        || ($scope['publication_scope'] ?? null) !== 'full_application_code_with_private_operational_data'
        || ($scope['private_runtime_publication_allowed'] ?? null) !== false) throw new RuntimeException('Full public code profile required');
    $public = [];
    foreach ($scope['files'] ?? [] as $row) {
        $name = $row['path'] ?? null;
        if (! is_string($name) || ! preg_match('~\A[A-Za-z0-9_./@+-]+\z~D', $name)
            || str_contains($name, '..') || str_starts_with($name, '/') || isset($public[$name])
            || array_intersect(explode('/', $name), ['.git', 'vendor', 'node_modules', 'storage'])
            || ! is_string($row['sha256'] ?? null) || ! preg_match('/\A[a-f0-9]{64}\z/D', $row['sha256'])
            || preg_match('~(?:\A|/)\.env|\A(?:runtime/|\.github/data/|resources/recurring-issues/|app/RuntimeConfig/Generated/)~', $name)) {
            throw new RuntimeException('Unreviewed public source inventory');
        }
        $public[$name] = $row['sha256'] ?? null;
    }
    $read = function (string $name) use ($root, $public): string {
        $path = $root.'/'.$name;
        if (! isset($public[$name]) || is_link($path) || realpath($path) !== $path || ! is_file($path) || filesize($path) > 2000000) {
            throw new RuntimeException('Expected a bounded public source file');
        }
        $raw = file_get_contents($path);
        if ($raw === false || hash('sha256', $raw) !== $public[$name]) throw new RuntimeException('Public source checksum differs');

        return $raw;
    };
    $configuration = json_decode($read('build/fixtures/runtime-policy.json'), true, 64, JSON_THROW_ON_ERROR);
    if (! is_array($configuration) || isset($configuration['extension'])) throw new RuntimeException('Synthetic base fixture required');
    $configuration['schedules'] = [];
    $configuration['extension'] = ['constants' => [], 'texts' => [], 'javascript' => []];
    $schema = json_decode($read('build/runtime/data-traits.schema.json'), true, 64, JSON_THROW_ON_ERROR);
    if (($schema['schema'] ?? null) !== 2 || ! is_array($schema['traits'] ?? null)) throw new RuntimeException('Public constant schema required');
    foreach ($schema['traits'] as $trait => $entries) {
        foreach ($entries as $name => $definition) {
            $configuration['extension']['constants'][$trait][$name] = match ($definition['type'] ?? null) {
                'array' => ['__php_array__' => []], 'string' => 'synthetic-fixture', 'int' => 10001,
                'float' => 1.25, 'bool' => false, 'null' => null,
                default => throw new RuntimeException('Unsupported synthetic constant type'),
            };
        }
    }
    foreach ($public as $name => $pin) {
        if (! preg_match('~\.(?:php|mjs|cjs|js)\z~D', $name)) continue;
        $raw = $read($name);
        preg_match_all('/extension\.texts\.(T_[a-f0-9]{24})/', $raw, $texts);
        foreach ($texts[1] as $key) $configuration['extension']['texts'][$key] = 'synthetic-fixture';
        preg_match_all('/__runtimeData\.(text|value|pattern)\("extension\.javascript\.(JS_[a-f0-9]{24})"\)/', $raw, $js, PREG_SET_ORDER);
        foreach ($js as $reference) {
            $configuration['extension']['javascript'][$reference[2]] = match ($reference[1]) {
                'text' => 'synthetic-fixture', 'value' => 10001,
                'pattern' => ['flags' => '', 'source' => '^synthetic$'],
            };
        }
    }

    return ['configuration' => $configuration, 'schema' => $schema,
        'proof' => ['real_operator_document_read' => false, 'schedules' => 0,
            'constant_traits' => count($schema['traits']), 'method_texts' => count($configuration['extension']['texts']),
            'javascript_values' => count($configuration['extension']['javascript']),
            'demo_data_only' => true, 'application_boot_test_still_required' => true]];
}
