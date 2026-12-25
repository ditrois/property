<?php

declare(strict_types=1);

namespace App\Services\OtherProducts;

use RuntimeException;

/** Read an immutable, non-web-root Patok asset set from the private release component. */
final class PatokOriginalMedia
{
    public const PREFIX = 'patok-original:';

    private const MAX_BYTES = 10_000_000;

    private const TYPES = ['jpg' => 'images', 'mov' => 'videos'];

    /** @return array{images: list<string>, videos: list<string>}|null */
    public function sources(): ?array
    {
        $entries = $this->entries();
        if ($entries === null) {
            return null;
        }

        $sources = ['images' => [], 'videos' => []];
        foreach ($entries as $name => $entry) {
            $sources[self::TYPES[pathinfo($name, PATHINFO_EXTENSION)]][] = self::PREFIX.$entry['sha256'];
        }

        return $sources;
    }

    public function bytes(string $reference): string
    {
        $digest = substr($reference, strlen(self::PREFIX));
        if (! str_starts_with($reference, self::PREFIX) || ! preg_match('/\A[a-f0-9]{64}\z/D', $digest)) {
            throw new RuntimeException('Invalid Patok source reference.');
        }

        foreach ($this->entries() ?? [] as $entry) {
            if ($entry['sha256'] !== $digest) {
                continue;
            }

            $limit = 4 * intdiv($entry['bytes'] + 2, 3);
            $document = $this->document($digest.'.json', $limit + 100);
            $encoded = $document['base64'] ?? null;
            $bytes = is_string($encoded) && strlen($encoded) === $limit ? base64_decode($encoded, true) : false;
            if ($bytes === false || strlen($bytes) !== $entry['bytes'] || hash('sha256', $bytes) !== $digest) {
                throw new RuntimeException('Private Patok asset does not match its recorded bytes.');
            }

            return $bytes;
        }

        throw new RuntimeException('Patok source reference is not in the private asset manifest.');
    }

    /** @return array<string, array{sha256: string, bytes: int}>|null */
    private function entries(): ?array
    {
        $path = base_path('.github/data/patok-originals/manifest.json');
        if (! file_exists($path) && ! is_link($path)) {
            return null;
        }
        $manifest = $this->document('manifest.json', 8192);
        $entries = $manifest['assets'] ?? null;
        if (($manifest['schema'] ?? null) !== 1 || ! is_array($entries) || count($entries) !== 5) {
            throw new RuntimeException('Private Patok manifest is incomplete.');
        }

        $hashes = [];
        $counts = ['jpg' => 0, 'mov' => 0];
        foreach ($entries as $name => $entry) {
            $extension = is_string($name) ? pathinfo($name, PATHINFO_EXTENSION) : '';
            $hash = is_array($entry) ? ($entry['sha256'] ?? null) : null;
            $bytes = is_array($entry) ? ($entry['bytes'] ?? null) : null;
            if (! isset(self::TYPES[$extension]) || ! preg_match('/\A[A-Za-z0-9_ ()-]+\.(jpg|mov)\z/D', $name)
                || ! is_string($hash) || ! preg_match('/\A[a-f0-9]{64}\z/D', $hash) || isset($hashes[$hash])
                || ! is_int($bytes) || $bytes < 1 || $bytes > self::MAX_BYTES) {
                throw new RuntimeException('Private Patok manifest contains an invalid asset.');
            }
            $hashes[$hash] = true;
            $counts[$extension]++;
        }
        if ($counts !== ['jpg' => 4, 'mov' => 1]) {
            throw new RuntimeException('Private Patok manifest must contain four photos and one video.');
        }

        return $entries;
    }

    private function document(string $name, int $limit): array
    {
        $path = base_path('.github/data/patok-originals/'.$name);
        $data = ! is_link($path) && is_file($path) && is_readable($path)
            ? file_get_contents($path, false, null, 0, $limit + 1)
            : false;
        if ($data === false || strlen($data) > $limit) {
            throw new RuntimeException('Private Patok data is missing or exceeds its size limit.');
        }
        $document = json_decode($data, true, 16, JSON_THROW_ON_ERROR);
        if (! is_array($document) || array_is_list($document)) {
            throw new RuntimeException('Private Patok data is not a JSON object.');
        }

        return $document;
    }
}
