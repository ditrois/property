<?php

namespace App\Services\IssueOperations;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
/**
 * Resolves the private Property tracker by its immutable GitHub repository ID.
 * A code repository reusing the old slug must never receive tracker writes.
 */
final readonly class PropertyTrackerIdentity
{
    use \App\RuntimeConfig\Generated\C_fbbdbb065f2899b562a8921e;
    public const LEGACY_REPOSITORY = 'ditrois/property';
    public const RENAMED_REPOSITORY = 'ditrois/property-private';
    private const API = 'https://api.github.com/repositories/' . self::REPOSITORY_ID;
    private const IDENTITY_ERROR = 'Private Property tracker identity or availability could not be verified; no issue operation is authorized.';
    private function __construct(public string $fullName)
    {
    }
    public static function routingEnabled(): bool
    {
        return config('recurring_issues.property_tracker_identity_enabled') === true;
    }
    /** No legacy slug fallback is permitted after numeric routing is enabled. */
    public static function forConfiguredDestination(string $repository, string $token): ?self
    {
        if (!self::routingEnabled()) {
            if (strtolower($repository) === self::RENAMED_REPOSITORY) {
                throw new RuntimeException('The renamed Property tracker requires numeric identity routing.');
            }
            return null;
        }
        if (!self::isTrackerName($repository)) {
            throw new RuntimeException('Configured destination is outside the private Property tracker.');
        }
        return self::resolve($token);
    }
    public static function resolve(string $token): self
    {
        if (trim($token) === '') {
            throw new RuntimeException('Cannot verify the private Property tracker without GitHub credentials.');
        }
        try {
            $response = Http::withToken($token)->withHeaders(['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28'])->withoutRedirecting()->connectTimeout(5)->timeout(10)->get(self::API);
        } catch (ConnectionException) {
            throw new RuntimeException('Cannot verify the private Property tracker: GitHub connection unavailable.');
        }
        if ($response->status() !== 200) {
            throw new RuntimeException(self::IDENTITY_ERROR);
        }
        return self::verifyMetadata($response->json());
    }
    public static function verifyMetadata(mixed $metadata): self
    {
        if (!is_array($metadata) || ($metadata['id'] ?? null) !== self::REPOSITORY_ID || ($metadata['owner']['login'] ?? null) !== 'ditrois' || !in_array($metadata['name'] ?? null, ['property', 'property-private'], true) || ($metadata['full_name'] ?? null) !== \App\Support\RuntimePolicy::text('extension.texts.T_0f2942d58dd7018d01433bd8') . $metadata['name'] || ($metadata['private'] ?? null) !== true || ($metadata['visibility'] ?? null) !== 'private' || ($metadata['has_issues'] ?? null) !== true || ($metadata['archived'] ?? null) !== false || ($metadata['disabled'] ?? null) !== false) {
            throw new RuntimeException(self::IDENTITY_ERROR);
        }
        return new self($metadata['full_name']);
    }
    public function issuesApi(): string
    {
        return $this->repositoryApi() . '/issues';
    }
    public function repositoryApi(): string
    {
        return self::API;
    }
    public static function isTrackerName(string $repository): bool
    {
        return in_array(strtolower($repository), [self::LEGACY_REPOSITORY, self::RENAMED_REPOSITORY], true);
    }
    /** For a trusted local record only; never fetch the stored URL. */
    public static function storedNumber(string $url, string $repository): ?int
    {
        $names = self::routingEnabled() && self::isTrackerName($repository) ? [self::LEGACY_REPOSITORY, self::RENAMED_REPOSITORY] : [$repository];
        foreach ($names as $name) {
            if (preg_match('#^https://github\.com/' . preg_quote($name, '#') . '/issues/([1-9][0-9]*)$#D', $url, $match) && (string) (int) $match[1] === $match[1]) {
                return (int) $match[1];
            }
        }
        return null;
    }
    /** Keep the input first; callers must disallow ambiguous persisted matches. */
    public static function storedAliases(string $url, string $repository): array
    {
        $number = self::storedNumber($url, $repository);
        if ($number === null || !self::routingEnabled() || !self::isTrackerName($repository)) {
            return [$url];
        }
        return array_values(array_unique([$url, 'https://github.com/' . self::LEGACY_REPOSITORY . '/issues/' . $number, 'https://github.com/' . self::RENAMED_REPOSITORY . '/issues/' . $number]));
    }
    public function issueApi(int $number): string
    {
        if ($number < 1) {
            throw new InvalidArgumentException('Invalid Property issue number.');
        }
        return $this->issuesApi() . '/' . $number;
    }
    public function issueUrl(int $number): string
    {
        if ($number < 1) {
            throw new InvalidArgumentException('Invalid Property issue number.');
        }
        return 'https://github.com/' . $this->fullName . '/issues/' . $number;
    }
}
