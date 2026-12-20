<?php

// The optional operator document is private data, not executable configuration.
$path = base_path('runtime/config/operator.json');
if (! is_file($path)) {
    return [];
}
if (is_link($path) || filesize($path) > 1_000_000) {
    throw new RuntimeException('Invalid private runtime configuration document');
}
$data = json_decode(file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
if (! is_array($data) || array_is_list($data)) {
    throw new RuntimeException('Expected a private runtime configuration object');
}

return $data;
