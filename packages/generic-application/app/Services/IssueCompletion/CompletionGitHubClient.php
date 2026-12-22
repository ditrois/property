<?php

namespace App\Services\IssueCompletion;

use App\Services\IssueOperations\PropertyTrackerIdentity;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class CompletionGitHubClient
{
    private const BASE = 'https://api.github.com/repos/ditrois/property';

    public int $calls = 0;

    private float $deadline;

    private ?PropertyTrackerIdentity $tracker = null;

    public function begin(): void
    {
        $this->calls = 0;
        $this->deadline = microtime(true) + 300;
        $this->tracker = null;
    }

    public function recentlyClosed(string $since): array
    {
        return $this->pages('/issues', ['state' => 'closed', 'since' => $since, 'sort' => 'updated', 'direction' => 'asc']);
    }

    public function comments(int $number): array
    {
        return $this->pages("/issues/{$number}/comments");
    }

    public function timeline(int $number): array
    {
        return $this->pages("/issues/{$number}/timeline");
    }

    public function issue(int $number): array
    {
        $data = $this->request('get', "/issues/{$number}")->json();
        if (! is_array($data) || ($data['number'] ?? null) !== $number
            || ! in_array($data['state'] ?? null, ['open', 'closed'], true) || isset($data['pull_request'])
            || ($data['state'] === 'closed' && (! array_key_exists('state_reason', $data) || ! array_key_exists('closed_at', $data)))) {
            throw new RuntimeException('Incomplete issue state from GitHub.');
        }

        return $data;
    }

    public function trusted(string $login): bool
    {
        $response = $this->request('get', '/collaborators/'.rawurlencode($login).'/permission', allowNotFound: true);
        if ($response->status() === 404) {
            return false;
        }
        $trusted = ['triage', 'write', 'maintain', 'admin'];
        if (! in_array($response->json('permission'), [...$trusted, 'read', 'none'], true)) {
            throw new RuntimeException('Incomplete collaborator permission response.');
        }

        return in_array($response->json('permission'), $trusted, true) || in_array($response->json('role_name'), $trusted, true);
    }

    /** Never retry a POST automatically; the persisted attempt must be reconciled. */
    public function comment(int $number, string $body): string
    {
        $response = $this->request('post', "/issues/{$number}/comments", ['body' => $body]);
        $url = $response->json('html_url');
        if ($response->status() !== 201 || ! $this->matchesCommentUrl($number, $url)) {
            throw new RuntimeException('Comment POST unconfirmed; reconcile before another attempt.');
        }

        return $url;
    }

    public function reopen(int $number): void
    {
        $response = $this->request('patch', "/issues/{$number}", ['state' => 'open']);
        if ($response->json('state') !== 'open' || $response->json('number') !== $number) {
            throw new RuntimeException('Reopen PATCH unconfirmed; retry must read the issue first.');
        }
    }

    public function matchesCommentUrl(int $number, mixed $url): bool
    {
        $repo = $this->tracker?->fullName ?? PropertyTrackerIdentity::LEGACY_REPOSITORY;

        return is_string($url)
            && preg_match('#^https://github\.com/'.preg_quote($repo, '#').'/issues/'.$number.'\#issuecomment-[1-9][0-9]*$#D', $url) === 1;
    }

    private function pages(string $path, array $query = []): array
    {
        $items = [];
        $start = hrtime(true);
        for ($page = 1; $page <= 100; $page++) {
            if ((hrtime(true) - $start) / 1_000_000_000 > 90) {
                throw new RuntimeException('GitHub pagination read deadline exceeded.');
            }
            $response = $this->request('get', $path, [...$query, 'per_page' => 100, 'page' => $page]);
            $data = $response->json();
            if (! is_array($data) || ! array_is_list($data) || array_filter($data, fn ($row) => ! is_array($row)) !== []) {
                throw new RuntimeException('Incomplete GitHub pagination response.');
            }
            array_push($items, ...$data);
            if (! str_contains($response->header('Link') ?? '', 'rel="next"')) {
                return $items;
            }
        }
        throw new RuntimeException('GitHub pagination safety limit exceeded.');
    }

    private function request(string $method, string $path, array $data = [], bool $allowNotFound = false)
    {
        $remaining = ($this->deadline ?? microtime(true) + 300) - microtime(true);
        if ($remaining < 1) {
            throw new RuntimeException('Completion guard API budget exceeded; remaining work will retry next hour.', 1001);
        }
        $token = config('recurring_issues.github_token');
        if (! is_string($token) || trim($token) === '') {
            throw new RuntimeException('Recurring GitHub token is not configured.', 1001);
        }
        if (PropertyTrackerIdentity::routingEnabled() && ($method !== 'get' || $this->tracker === null)) {
            $this->tracker = null;
            $this->calls++;
            $this->tracker = PropertyTrackerIdentity::resolve($token);
        }
        $this->calls++;
        try {
            $request = Http::withToken($token)->acceptJson()->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])
                ->connectTimeout(min(10, $remaining))->timeout(min(30, $remaining));
            if ($this->tracker) {
                $request->withoutRedirecting();
            }
            $response = $request->{$method}(($this->tracker?->repositoryApi() ?? self::BASE).$path, $data);
        } catch (Throwable) {
            throw new RuntimeException('GitHub request failed before confirmation.');
        }
        if (! $response->successful() && ! ($allowNotFound && $response->status() === 404)) {
            throw new RuntimeException("GitHub {$method} request failed (HTTP {$response->status()}).", $response->status());
        }

        return $response;
    }
}
