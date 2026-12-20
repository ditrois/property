<?php

namespace App\Support;

use RuntimeException;

/** Typed operator configuration; there are no operator-specific fallback values. */
final class RuntimePolicy
{
    public static function value(string $key): mixed
    {
        $value = config('runtime_private.'.$key);
        if ($value === null) {
            throw new RuntimeException('Required runtime policy is not configured: '.$key);
        }

        return $value;
    }

    public static function text(string $key): string
    {
        $value = self::value($key);
        if (! is_string($value) || trim($value) === '') {
            throw new RuntimeException('Expected non-empty runtime policy text: '.$key);
        }

        return $value;
    }

    public static function integer(string $key): int
    {
        $value = self::value($key);
        if (! is_int($value) || $value < 1) {
            throw new RuntimeException('Expected positive runtime policy integer: '.$key);
        }

        return $value;
    }

    public static function strings(string $key): array
    {
        $value = self::value($key);
        if (! is_array($value) || ! array_is_list($value) || $value === []
            || array_filter($value, fn ($item) => ! is_string($item) || trim($item) === '')) {
            throw new RuntimeException('Expected a non-empty runtime policy string list: '.$key);
        }

        return $value;
    }
}
