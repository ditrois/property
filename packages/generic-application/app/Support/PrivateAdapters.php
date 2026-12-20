<?php

namespace App\Support;

use RuntimeException;

/** Explicit private bindings. Missing bindings must never select another adapter. */
final class PrivateAdapters
{
    public static function register(): void
    {
        $bindings = config('runtime_private.adapters', []);
        if (! is_array($bindings)) {
            throw new RuntimeException('Invalid private adapter registry');
        }
        foreach ($bindings as $key => $unused) {
            $class = self::className($key);
            $alias = 'App\\PrivateAdapters\\'.str_replace('_', '', ucfirst($key));
            if (class_exists($alias, false)) {
                if ((new \ReflectionClass($alias))->getName() !== (new \ReflectionClass($class))->getName()) {
                    throw new RuntimeException('Private adapter alias collision');
                }
            } elseif (! class_alias($class, $alias)) {
                throw new RuntimeException('Private adapter alias failed');
            }
        }
    }

    public static function sourcePath(string $key): string
    {
        return 'app/'.str_replace('\\', '/', substr(self::className($key), 4)).'.php';
    }

    public static function className(string $key): string
    {
        if (! preg_match('/^adapter_[0-9]{4}$/D', $key)) {
            throw new RuntimeException('Invalid private adapter key');
        }
        $class = config('runtime_private.adapters.'.$key);
        if (! is_string($class) || ! preg_match('/^App\\\\Services\\\\[A-Za-z][A-Za-z0-9_]*$/D', $class)
            || ! class_exists($class)) {
            throw new RuntimeException('Private adapter is unavailable: '.$key);
        }

        return $class;
    }

    public static function constant(string $key, string $name): mixed
    {
        if (! preg_match('/^[A-Z][A-Z0-9_]*$/D', $name)) {
            throw new RuntimeException('Invalid private adapter constant');
        }
        $constant = self::className($key).'::'.$name;
        if (! defined($constant)) {
            throw new RuntimeException('Private adapter constant is unavailable');
        }

        return constant($constant);
    }
}
