<?php

namespace App\Services\RecurringIssues;

use App\Services\IssueOperations\PropertyTrackerIdentity;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
class RecurringGitHubClient
{
    private array $issueCache = [];
    private ?PropertyTrackerIdentity $propertyTracker = null;
    public function __construct(private ?string $token = null)
    {
    }
    /** Fully paginate without search-index delays; any failed page fails closed. */
    public function issues(string $repository, string $state = 'open', bool $refresh = false): array
    {
        $this->validateRepository($repository);
        if (!in_array($state, ['open', 'all'], true)) {
            throw new InvalidArgumentException('Unsupported recurring issue lookup state.');
        }
        $tracker = $this->tracker($repository, $refresh);
        $cacheKey = ($tracker ? PropertyTrackerIdentity::REPOSITORY_ID : $repository) . ':' . $state;
        if (!$refresh && array_key_exists($cacheKey, $this->issueCache)) {
            return $this->issueCache[$cacheKey];
        }
        $issues = [];
        $started = hrtime(true);
        for ($page = 1; $page <= 100; $page++) {
            $remaining = 90 - (hrtime(true) - $started) / 1000000000;
            if ($remaining < 1) {
                throw new RuntimeException('GitHub issue pagination exceeded the 90-second read deadline; no issue may be created.');
            }
            $response = $this->request($tracker)->timeout(min(30, $remaining))->get($this->endpoint($repository, $tracker), ['state' => $state, 'per_page' => 100, 'page' => $page, 'sort' => 'created', 'direction' => 'desc']);
            $data = $response->json();
            if (!$response->successful() || !is_array($data) || !array_is_list($data)) {
                throw new RuntimeException("GitHub issue lookup failed (HTTP {$response->status()}, page {$page}).");
            }
            foreach ($data as $issue) {
                if (!is_array($issue) || !is_int($issue['number'] ?? null) || !is_string($issue['title'] ?? null) || !in_array($issue['state'] ?? null, ['open', 'closed'], true) || !array_key_exists('body', $issue) || !is_string($issue['body']) && $issue['body'] !== null || !is_array($issue['labels'] ?? null) || !is_array($issue['assignees'] ?? null)) {
                    throw new RuntimeException("GitHub returned an incomplete issue on page {$page}.");
                }
                if (!array_key_exists('pull_request', $issue)) {
                    $issues[] = $issue;
                }
            }
            $hasNext = str_contains($response->header('Link') ?? '', 'rel="next"');
            if (!$hasNext && count($data) < 100) {
                return $this->issueCache[$cacheKey] = $issues;
            }
        }
        throw new RuntimeException('GitHub issue pagination exceeded the safe limit; no issue may be created.');
    }
    /** Deliberately no HTTP retry: a failed POST may already have created the issue. */
    public function create(string $repository, array $payload): string
    {
        $this->validateRepository($repository);
        $tracker = $this->tracker($repository, true);
        $this->invalidateIssueCache($repository, $tracker !== null);
        $response = $this->request($tracker)->post($this->endpoint($repository, $tracker), $payload);
        $url = $response->json('html_url');
        $destination = $tracker?->fullName ?? $repository;
        if ($response->status() !== 201 || !is_string($url) || !preg_match('#^https://github\.com/' . preg_quote($destination, '#') . '/issues/([1-9][0-9]*)$#D', $url, $match) || $tracker && $response->json('number') !== (int) $match[1]) {
            throw new RuntimeException("GitHub issue creation was not confirmed (HTTP {$response->status()}); reconcile before any retry.");
        }
        return $url;
    }
    public function issue(string $repository, int $number): array
    {
        $this->validateRepository($repository);
        $response = $this->plannerIssue($repository, $number);
        $issue = $response->json();
        if (!$response->successful() || !is_array($issue) || ($issue['number'] ?? null) !== $number || !in_array($issue['state'] ?? null, ['open', 'closed'], true) || isset($issue['pull_request'])) {
            throw new RuntimeException('Cannot confirm the previous work-log issue state.');
        }
        return $issue;
    }
    /** No automatic mutation retry: callers reconcile the desired Project state. */
    public function graphql(string $query, array $variables): array
    {
        $response = $this->request()->post('https://api.github.com/graphql', ['query' => $query, 'variables' => $variables]);
        $data = $response->json('data');
        if (!$response->successful() || $response->json('errors') || !is_array($data)) {
            throw new RuntimeException('Recurring issue Project request was not confirmed; reconcile before retrying.');
        }
        return $data;
    }
    /** Fully read comments so an interrupted daily reminder cannot post twice. */
    public function comments(string $repository, int $number): array
    {
        $this->validateRepository($repository);
        $tracker = $this->tracker($repository);
        $endpoint = $this->numberEndpoint($repository, $number, $tracker) . '/comments';
        $comments = [];
        $started = hrtime(true);
        for ($page = 1; $page <= 100; $page++) {
            $remaining = 90 - (hrtime(true) - $started) / 1000000000;
            if ($remaining < 1) {
                throw new RuntimeException('Work-log comment pagination exceeded its read deadline.');
            }
            $response = $this->request($tracker)->timeout(min(30, $remaining))->get($endpoint, ['per_page' => 100, 'page' => $page]);
            $data = $response->json();
            if (!$response->successful() || !is_array($data) || !array_is_list($data)) {
                throw new RuntimeException('Work-log comment lookup failed; no reminder may be posted.');
            }
            foreach ($data as $comment) {
                if (!is_array($comment) || !is_int($comment['id'] ?? null) || !is_string($comment['body'] ?? null)) {
                    throw new RuntimeException('GitHub returned an incomplete work-log comment.');
                }
                $comments[] = $comment;
            }
            if (!str_contains($response->header('Link') ?? '', 'rel="next"') && count($data) < 100) {
                return $comments;
            }
        }
        throw new RuntimeException('Work-log comment pagination exceeded the safe limit.');
    }
    /** A failed POST may have succeeded. The occurrence ledger must reconcile it. */
    public function comment(string $repository, int $number, string $body): string
    {
        $this->validateRepository($repository);
        $tracker = $this->tracker($repository, true);
        $this->invalidateIssueCache($repository, $tracker !== null);
        $response = $this->request($tracker)->post($this->numberEndpoint($repository, $number, $tracker) . '/comments', ['body' => $body]);
        $url = $response->json('html_url');
        $issueUrl = $tracker?->issueUrl($number) ?? $this->issueUrl($repository, $number);
        if ($response->status() !== 201 || !is_string($url) || !preg_match('#^' . preg_quote($issueUrl, '#') . '\#issuecomment-[1-9][0-9]*$#D', $url)) {
            throw new RuntimeException('Work-log reminder POST is unconfirmed; reconcile before retrying.');
        }
        return $url;
    }
    /** Closing is idempotent; callers reconcile the returned state after a lost response. */
    public function complete(string $repository, int $number): array
    {
        $this->validateRepository($repository);
        $response = $this->patchPlannerIssue($repository, $number, ['state' => 'closed', 'state_reason' => 'completed']);
        $issue = $response->json();
        if ($response->status() !== 200 || !is_array($issue) || ($issue['number'] ?? null) !== $number || ($issue['state'] ?? null) !== 'closed' || ($issue['state_reason'] ?? null) !== 'completed' || isset($issue['pull_request'])) {
            throw new RuntimeException('Property reminder closure is unconfirmed; reconcile its state before retrying.');
        }
        return $issue;
    }
    public function issueUrl(string $repository, int $number): string
    {
        $this->validateRepository($repository);
        return $this->tracker($repository)?->issueUrl($number) ?? 'https://github.com/' . $repository . '/issues/' . $number;
    }
    /** Repository-keyed local state stays on its existing Property key across rename. */
    public static function historyRepository(string $repository): string
    {
        return config('recurring_issues.property_tracker_identity_enabled') === true && PropertyTrackerIdentity::isTrackerName($repository) ? PropertyTrackerIdentity::LEGACY_REPOSITORY : $repository;
    }
    /** Interpret a trusted occurrence/ledger URL; the URL is never a request target. */
    public function recordedIssueNumber(string $repository, string $url): int
    {
        $this->validateRepository($repository);
        $this->tracker($repository);
        $url = SeratusRepositoryRename::issueUrl($repository, $url);
        return PropertyTrackerIdentity::storedNumber($url, $repository) ?? throw new InvalidArgumentException('Recorded issue URL is outside its recurring task repository.');
    }
    public function plannerIssue(string $repository, int $number): Response
    {
        $this->validateRepository($repository);
        $tracker = $this->tracker($repository);
        return $this->request($tracker)->get($this->numberEndpoint($repository, $number, $tracker));
    }
    public function patchPlannerIssue(string $repository, int $number, array $payload): Response
    {
        $this->validateRepository($repository);
        $tracker = $this->tracker($repository, true);
        $this->invalidateIssueCache($repository, $tracker !== null);
        return $this->request($tracker)->patch($this->numberEndpoint($repository, $number, $tracker), $payload);
    }
    public function plannerLedger(string $repository, string $path): Response
    {
        $this->validateRepository($repository);
        if (!preg_match('#^\.github/(?:data/)?[A-Za-z0-9_-][A-Za-z0-9_.-]*\.json$#D', $path)) {
            throw new InvalidArgumentException('Invalid recurring planner ledger path.');
        }
        $tracker = $this->tracker($repository);
        $base = $tracker?->repositoryApi() ?? 'https://api.github.com/repos/' . $repository;
        $response = $this->request($tracker)->get($base . '/contents/' . $path);
        if ($response->successful() && $response->json('encoding') === 'none' && preg_match('/^[a-f0-9]{40}$/D', (string) $response->json('sha'))) {
            return $this->request($tracker)->get($base . '/git/blobs/' . $response->json('sha'));
        }
        return $response;
    }
    private function token(): string
    {
        $token = $this->token ?? config('recurring_issues.github_token');
        if (!is_string($token) || trim($token) === '') {
            throw new RuntimeException('Recurring GitHub token is not configured.');
        }
        return $token;
    }
    private function request(?PropertyTrackerIdentity $tracker = null): PendingRequest
    {
        $request = Http::withToken($this->token())->acceptJson()->withHeaders(['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28'])->connectTimeout(10)->timeout(30);
        return $tracker ? $request->withoutRedirecting() : $request;
    }
    private function tracker(string $repository, bool $refresh = false): ?PropertyTrackerIdentity
    {
        if (!PropertyTrackerIdentity::isTrackerName($repository)) {
            return null;
        }
        if (config('recurring_issues.property_tracker_identity_enabled') !== true) {
            if (strtolower($repository) === PropertyTrackerIdentity::RENAMED_REPOSITORY) {
                throw new RuntimeException('The renamed Property tracker requires numeric identity routing.');
            }
            return null;
        }
        if ($refresh) {
            $this->propertyTracker = null;
            $this->invalidateIssueCache($repository, true);
        }
        return $this->propertyTracker ??= PropertyTrackerIdentity::resolve($this->token());
    }
    private function invalidateIssueCache(string $repository, bool $byId): void
    {
        $key = $byId ? PropertyTrackerIdentity::REPOSITORY_ID : $repository;
        unset($this->issueCache[$key . ':open'], $this->issueCache[$key . ':all']);
    }
    private function endpoint(string $repository, ?PropertyTrackerIdentity $tracker): string
    {
        return $tracker?->issuesApi() ?? 'https://api.github.com/repos/' . $repository . '/issues';
    }
    private function numberEndpoint(string $repository, int $number, ?PropertyTrackerIdentity $tracker): string
    {
        return $tracker?->issueApi($number) ?? $this->endpoint($repository, null) . '/' . $number;
    }
    private function validateRepository(string $repository): void
    {
        if (strtolower($repository) === \App\Support\RuntimePolicy::text('extension.texts.T_d0b9901fcf1bfb9f33e588c1')) {
            throw new InvalidArgumentException('Seratus issues belong to seratus-art-private, not the public code repository.');
        }
        if (!preg_match(\App\Support\RuntimePolicy::text('extension.texts.T_86ca86aa0cb723985319142a'), $repository)) {
            throw new InvalidArgumentException('Recurring issues may only target explicitly catalogued Ditrois repositories.');
        }
    }
}
