<?php

declare(strict_types=1);

namespace App\Support;

/** Read immutable release data before Laravel's configuration repository exists. */
final class RuntimeData
{
    public static function text(string $key): string
    {
        $value = self::fromDocument(dirname(__DIR__, 2).'/runtime/config/operator.json', $key);
        if (! is_string($value) || trim($value) === '') {
            throw new \RuntimeException('Expected a configured non-empty runtime text');
        }

        return $value;
    }

    /** Pure, bounded JSON lookup; never evaluates a configuration file. */
    public static function fromDocument(string $path, string $key): mixed
    {
        if ($key === '' || ! preg_match('/\A[A-Za-z0-9_]+(?:\.[A-Za-z0-9_]+)*\z/D', $key)
            || is_link($path) || ! is_file($path)) {
            throw new \RuntimeException('Required runtime data is unavailable');
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) throw new \RuntimeException('Runtime data cannot be read');
        try {
            $stat = fstat($handle);
            if ($stat === false || ($stat['mode'] & 0170000) !== 0100000 || $stat['size'] < 2 || $stat['size'] > 1000000) {
                throw new \RuntimeException('Runtime data must be a bounded regular file');
            }
            $raw = stream_get_contents($handle, 1000001);
            if ($raw === false || strlen($raw) !== $stat['size']) throw new \RuntimeException('Runtime data changed while reading');
        } finally {
            fclose($handle);
        }
        $data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        if (! is_array($data) || array_is_list($data)) throw new \RuntimeException('Runtime data object required');
        foreach (explode('.', $key) as $segment) {
            if (! is_array($data) || ! array_key_exists($segment, $data)) {
                throw new \RuntimeException('Required runtime data key is unavailable');
            }
            $data = $data[$segment];
        }

        return $data;
    }
}
