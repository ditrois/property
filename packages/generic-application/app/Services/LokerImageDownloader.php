<?php

namespace App\Services;

use App\Exceptions\LokerMediaUnavailable;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\ResponseInterface;

/** Only this service fetches vacancy posters; legacy media flows are unchanged. */
class LokerImageDownloader
{
    public const MAX_BYTES = 8 * 1024 * 1024;

    public const MAX_TOTAL_BYTES = 64 * 1024 * 1024;

    public const DOWNLOAD_BUDGET_SECONDS = 120;

    public static function host(string $url): string
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        if (! filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || (isset($parts['port']) && $parts['port'] !== 443)
            || ! preg_match('/\A[a-z0-9.-]+\z/D', $host) || ! str_contains($host, '.')
            || preg_match('/\.(localhost|local|internal|test)\.?$/i', $host)
            || (filter_var($host, FILTER_VALIDATE_IP) && ! self::isPublicIp($host))) {
            throw new LokerMediaUnavailable('Poster must use a public HTTPS host on port 443, without credentials or fragments.');
        }

        return $host;
    }

    public static function isPublicIp(string $ip): bool
    {
        $packed = @inet_pton($ip);

        return $packed !== false && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false
            && (strlen($packed) !== 4 || ord($packed[0]) < 224)
            // Global unicast only: translation prefixes (e.g. NAT64) can
            // encode private IPv4 destinations despite passing PHP's flag.
            && (strlen($packed) !== 16 || (ord($packed[0]) & 0xE0) === 0x20);
    }

    protected function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);

        return array_values(array_unique(array_filter(array_map(
            fn ($record) => $record['ip'] ?? $record['ipv6'] ?? null, $records ?: [],
        ))));
    }

    public function download(string $url, string $path, float $deadline, int $remainingBytes): int
    {
        try {
            $host = self::host($url);
            $ips = $this->resolve($host);
            if ($ips === [] || count(array_filter($ips, fn ($ip) => ! self::isPublicIp($ip))) > 0) {
                throw new LokerMediaUnavailable('Poster DNS is unavailable or contains a non-public address.');
            }
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                throw new LokerMediaUnavailable('Vacancy download time budget exhausted.');
            }
            if (! extension_loaded('curl')) {
                throw new LokerMediaUnavailable('Pinned poster downloads require cURL.');
            }
            $limit = min(self::MAX_BYTES, $remainingBytes);
            if ($limit <= 0) {
                throw new LokerMediaUnavailable('Vacancy download byte budget exhausted.');
            }
            $ip = str_contains($ips[0], ':') ? '['.$ips[0].']' : $ips[0];
            $response = Http::connectTimeout(min(15, $remaining))->timeout(min(90, $remaining))
                ->withOptions([
                    'allow_redirects' => false,
                    'proxy' => '',
                    'stream' => false, // cURL transport, not the unpinned PHP stream handler.
                    'curl' => [CURLOPT_RESOLVE => ["{$host}:443:{$ip}"]],
                    'sink' => $path,
                    'on_headers' => function (ResponseInterface $response) use ($limit): void {
                        $this->validateHeaders($response, $limit);
                    },
                    'progress' => function ($total, $downloaded) use ($deadline, $limit): void {
                        if ($downloaded > $limit || $total > $limit || microtime(true) >= $deadline) {
                            throw new LokerMediaUnavailable('Poster download exceeded its byte/time budget.');
                        }
                    },
                ])->get($url);
            if (! $response->successful()) {
                throw new LokerMediaUnavailable('Poster returned HTTP '.$response->status().'; redirects are not followed.');
            }
            $this->validateHeaders($response->toPsrResponse(), $limit);
            clearstatcache(true, $path);
            $size = is_file($path) ? filesize($path) : 0;
            if ($size <= 0 || $size > $limit || microtime(true) >= $deadline) {
                throw new LokerMediaUnavailable('Poster is empty or exceeds its byte/time budget.');
            }
            $info = @getimagesize($path);
            if (! $info || ! in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)
                || $info[0] > 6000 || $info[1] > 6000 || $info[0] * $info[1] > 20_000_000) {
                throw new LokerMediaUnavailable('Poster must be JPEG, PNG or WebP within 6000 px per edge and 20 megapixels.');
            }
            $decoded = @imagecreatefromstring(file_get_contents($path));
            if ($decoded === false) {
                throw new LokerMediaUnavailable('Poster could not be decoded as an image.');
            }
            unset($decoded);

            return $size;
        } catch (\Throwable $exception) {
            @unlink($path); // Only the caller's temporary download, never source media.
            if ($exception instanceof LokerMediaUnavailable) {
                throw $exception;
            }
            throw new LokerMediaUnavailable('Poster download failed safely.', previous: $exception);
        }
    }

    private function validateHeaders(ResponseInterface $response, int $limit): void
    {
        $length = $response->getHeaderLine('Content-Length');
        $mime = strtolower(trim(explode(';', $response->getHeaderLine('Content-Type'))[0]));
        if (($length !== '' && (! ctype_digit($length) || (float) $length > $limit))
            || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new LokerMediaUnavailable('Poster response has an unsupported type or oversized Content-Length.');
        }
    }
}
