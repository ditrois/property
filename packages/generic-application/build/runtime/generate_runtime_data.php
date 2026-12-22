<?php

declare(strict_types=1);

/** Compile typed private JSON data to constant-only traits; no eval/includes. */
function runtimeDataTraits(array $schema, array $configuration): array
{
    if (array_keys($schema) !== ['schema', 'traits'] || $schema['schema'] !== 2 || ! is_array($schema['traits'])) {
        throw new RuntimeException('Unreviewed runtime data schema');
    }
    $actual = $configuration['extension']['constants'] ?? null;
    if (! is_array($actual) || array_diff_key($schema['traits'], $actual) || array_diff_key($actual, $schema['traits'])) {
        throw new RuntimeException('Private constant data does not match the public schema');
    }
    $files = [];
    $decodeData = function (mixed $value, int $depth = 0) use (&$decodeData): mixed {
        if ($depth > 24) throw new RuntimeException('Private data nesting limit');
        if (is_array($value)) {
            // JSON objects have no semantic key order. Store PHP arrays as an
            // explicit ordered pair list so canonical JSON cannot reorder
            // historical mappings, created IDs or subsequent reconciliation.
            if (array_keys($value) !== ['__php_array__'] || ! is_array($value['__php_array__']) || ! array_is_list($value['__php_array__'])) {
                throw new RuntimeException('PHP arrays require an explicit ordered data encoding');
            }
            $decoded = [];
            foreach ($value['__php_array__'] as $pair) {
                if (! is_array($pair) || ! array_is_list($pair) || count($pair) !== 2
                    || (! is_int($pair[0]) && ! is_string($pair[0])) || array_key_exists($pair[0], $decoded)) {
                    throw new RuntimeException('Invalid or duplicate ordered PHP array key');
                }
                $decoded[$pair[0]] = $decodeData($pair[1], $depth + 1);
            }
            return $decoded;
        } elseif (! is_string($value) && ! is_int($value) && ! is_bool($value) && $value !== null && (! is_float($value) || ! is_finite($value))) {
            throw new RuntimeException('Only JSON scalar/array data may be compiled');
        }
        return $value;
    };
    foreach ($schema['traits'] as $trait => $entries) {
        if (! is_string($trait) || ! preg_match('/\AC_[a-f0-9]{24}\z/D', $trait) || ! is_array($entries) || $entries === []) {
            throw new RuntimeException('Unreviewed generated trait identity');
        }
        if (! is_array($actual[$trait]) || array_diff_key($entries, $actual[$trait]) || array_diff_key($actual[$trait], $entries)) {
            throw new RuntimeException('Private constant inventory differs');
        }
        $orders = [];
        foreach ($entries as $definition) {
            if (! is_array($definition) || ! isset($definition['order']) || ! is_int($definition['order'])) {
                throw new RuntimeException('Explicit constant declaration order required');
            }
            $orders[] = $definition['order'];
        }
        sort($orders);
        if ($orders !== range(0, count($entries) - 1)) throw new RuntimeException('Constant order differs');
        uasort($entries, fn (array $a, array $b): int => $a['order'] <=> $b['order']);
        $body = "<?php\n\ndeclare(strict_types=1);\n\nnamespace App\\RuntimeConfig\\Generated;\n\ntrait ".$trait."\n{\n";
        foreach ($entries as $name => $definition) {
            if (! is_string($name) || ! preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/D', $name)
                || ! is_array($definition) || count($definition) !== 3 || array_diff(array_keys($definition), ['flags', 'type', 'order'])
                || ! in_array($definition['flags'], [0, 1, 2, 4, 33, 34, 36], true)
                || ! in_array($definition['type'], ['string', 'int', 'float', 'array', 'bool', 'null'], true)) {
                throw new RuntimeException('Unreviewed public constant declaration');
            }
            $value = $decodeData($actual[$trait][$name]);
            if (get_debug_type($value) !== $definition['type']) throw new RuntimeException('Private constant type changed');
            $flags = $definition['flags'];$visibility = ($flags & 4) ? 'private' : (($flags & 2) ? 'protected' : 'public');
            $body .= '    '.(($flags & 32) ? 'final ' : '').$visibility.' const '.$name.' = '.var_export($value, true).";\n\n";
        }
        $body .= "}\n";
        // Tokenization confirms that all encoded quotes remain PHP strings;
        // parsing here does not execute a generated trait or user data.
        token_get_all($body, TOKEN_PARSE);
        $files['app/RuntimeConfig/Generated/'.$trait.'.php'] = $body;
    }

    return $files;
}
