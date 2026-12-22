<?php

namespace App\Services;

use App\Services\IssueOperations\PropertyTrackerIdentity;
use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Thin wrapper around the GitHub Issues REST API for creating issues.
 *
 * Used by Rumah123 export to file an issue with ZIP download links
 * each time an export runs. Gracefully degrades when no GITHUB_TOKEN
 * is configured — logs a warning and returns null instead of throwing.
 */
class GitHubIssueCreator
{
    public const PROPERTY_STATUS_GRACE_DAYS = 14;

    public function propertyStatusDeadlineBlock(Carbon $createdAt): string
    {
        $start = $createdAt->copy()->timezone('Asia/Makassar')->locale('id');
        $end = $start->copy()->addDays(self::PROPERTY_STATUS_GRACE_DAYS);
        $format = fn (Carbon $date) => $date->translatedFormat('d F Y').' pukul '.$date->format('H:i:s').' WITA';
        $created = $format($start);
        $deadline = $format($end);

        return <<<BODY
        <!-- property-status-grace-deadline:start -->
        ## Tenggat konfirmasi status

        - Pengingat dibuat: **{$created}**.
        - Akhir masa tenggang 14 hari: **{$deadline}**.

        Properti tetap **Published** sampai batas tersebut. Jika belum ada konfirmasi baru, properti hanya dapat menjadi **Expired setelah melewati tanggal dan jam akhir masa tenggang**, pada pemeriksaan scheduler harian pukul **04.00 WITA** berikutnya.
        <!-- property-status-grace-deadline:end -->
        BODY;
    }

    /**
     * Publish the exact deadline using GitHub's creation timestamp before a
     * reminder becomes an expiry timer. A lost PATCH response is reconciled
     * by reading the existing block; never recreate the issue or reset its age.
     */
    public function finalizePropertyStatusReminder(string $url): ?Carbon
    {
        $token = config('rumah123.github_token');
        $repo = config('rumah123.github_repo');
        if (empty($token) || ($number = PropertyTrackerIdentity::storedNumber($url, $repo)) === null) {
            return null;
        }
        try {
            [$request, $issues, $destination] = $this->route($repo, $token);
            $response = $request->get($issues.'/'.$number);
            $issue = $response->json();
            if (! $response->successful() || ! is_array($issue) || isset($issue['pull_request'])
                || ($issue['html_url'] ?? null) !== 'https://github.com/'.$destination.'/issues/'.$number || ! is_string($issue['body'] ?? null)
                || ! is_string($issue['created_at'] ?? null)
                || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $issue['created_at'])
                || ! preg_match('/<!-- property-status-reminder:\d+:[a-f0-9]{64} -->/', $issue['body'])) {
                return null;
            }
            $createdAt = Carbon::parse($issue['created_at'], 'UTC');
            if ($createdAt->format('Y-m-d\TH:i:s\Z') !== $issue['created_at'] || $createdAt->gt(now())) {
                return null;
            }
            $block = $this->propertyStatusDeadlineBlock($createdAt);
            if (str_contains($issue['body'], $block)) {
                return $createdAt;
            }
            // An edited or partial deadline needs review, not an overwrite.
            if (str_contains($issue['body'], 'property-status-grace-deadline:')) {
                return null;
            }
            $body = $block."\n\n".$issue['body'];
            [$writer, $writeIssues] = $this->route($repo, $token);
            $updated = $writer->patch($writeIssues.'/'.$number, ['body' => $body]);
            if ($updated->status() !== 200 || $updated->json('body') !== $body) {
                return null;
            }

            return $createdAt;
        } catch (\Throwable $exception) {
            Log::warning('GitHubIssueCreator: property reminder deadline unavailable', ['exception' => get_class($exception)]);

            return null;
        }
    }

    /**
     * Recover acknowledged or ambiguous reminder creates before retrying. Closed
     * issues still count: closing GitHub work is not a property confirmation.
     * Missing credentials or an incomplete lookup must never permit a create.
     *
     * @return array{ok: bool, issues: array<string, array{url: string, created_at: string}>}
     */
    public function findPropertyStatusReminders(array $markers): array
    {
        $token = config('rumah123.github_token');
        $repo = config('rumah123.github_repo');
        $found = [];
        if (empty($token)) {
            return ['ok' => false, 'issues' => []];
        }
        try {
            [$request, $endpoint, $destination] = $this->route($repo, $token);
            for ($page = 1; $page <= 20; $page++) {
                $response = $request->get($endpoint, [
                    'state' => 'all', 'labels' => 'property-status-reminder',
                    'per_page' => 100, 'page' => $page,
                ]);
                $issues = $response->json();
                if (! $response->successful() || ! is_array($issues) || ! array_is_list($issues)) {
                    return ['ok' => false, 'issues' => []];
                }
                foreach ($issues as $issue) {
                    if (isset($issue['pull_request'])) {
                        continue;
                    }
                    if (! is_string($issue['body'] ?? null) || ! is_string($issue['created_at'] ?? null)
                        || ! is_string($issue['html_url'] ?? null)
                        || ! $this->confirmsIssueUrl($destination, $issue['html_url'])) {
                        return ['ok' => false, 'issues' => []];
                    }
                    foreach ($markers as $marker) {
                        if (str_contains($issue['body'], $marker)) {
                            $found[$marker] ??= ['url' => $issue['html_url'], 'created_at' => $issue['created_at']];
                        }
                    }
                }
                if (count($issues) < 100 && ! str_contains($response->header('Link') ?? '', 'rel="next"')) {
                    return ['ok' => true, 'issues' => $found];
                }
            }
        } catch (\Throwable $exception) {
            Log::warning('GitHubIssueCreator: property reminder lookup unavailable', ['exception' => get_class($exception)]);
        }

        return ['ok' => false, 'issues' => []];
    }

    /** A durable open-incident guard; failure/partial lookup must fail closed. */
    public function findOpenBufferQuotaIssue(array $accountIds): array
    {
        $token = config('rumah123.github_token');
        $repo = config('rumah123.github_repo');
        if (empty($token) || $accountIds === []) {
            return ['ok' => false, 'url' => null];
        }
        try {
            [$request, $endpoint, $destination] = $this->route($repo, $token);
            for ($page = 1; $page <= 20; $page++) {
                $response = $request->timeout(15)->get($endpoint, [
                    'state' => 'open', 'labels' => 'posting-failure', 'per_page' => 100,
                    'sort' => 'created', 'direction' => 'asc', 'page' => $page,
                ]);
                $issues = $response->json();
                if (! $response->successful() || ! is_array($issues) || ! array_is_list($issues)) {
                    return ['ok' => false, 'url' => null];
                }
                foreach ($issues as $issue) {
                    if (! is_array($issue) || ! isset($issue['body'], $issue['html_url'], $issue['state'])) {
                        return ['ok' => false, 'url' => null];
                    }
                    if (isset($issue['pull_request']) || $issue['state'] !== 'open'
                        || ! BufferRateLimit::isQuotaError($issue['body'])) {
                        continue;
                    }
                    foreach ($accountIds as $id) {
                        if (preg_match('/^\|\s*Buffer account\s*\|\s*'.preg_quote((string) $id, '/').'\s*\|/m', $issue['body'])) {
                            return $this->confirmsIssueUrl($destination, $issue['html_url'])
                                ? ['ok' => true, 'url' => $issue['html_url']]
                                : ['ok' => false, 'url' => null];
                        }
                    }
                }
                if (count($issues) < 100 && ! str_contains($response->header('Link') ?? '', 'rel="next"')) {
                    return ['ok' => true, 'url' => null];
                }
            }
        } catch (\Throwable $exception) {
            Log::warning('GitHubIssueCreator: quota incident lookup unavailable', ['exception' => get_class($exception)]);
        }

        return ['ok' => false, 'url' => null];
    }

    /**
     * Return true when the repository has an open issue carrying the label.
     * Null means the check could not be performed safely; callers that use
     * this as a duplicate guard must fail closed and create nothing.
     */
    public function hasOpenIssueWithLabel(string $label): ?bool
    {
        $token = config('rumah123.github_token');
        $repo = config('rumah123.github_repo');

        if (empty($token)) {
            Log::warning('GitHubIssueCreator: no GITHUB_TOKEN configured, skipping issue lookup', [
                'label' => $label,
                'repo' => $repo,
            ]);

            return null;
        }

        try {
            [$request, $endpoint] = $this->route($repo, $token);
            $response = $request->get($endpoint, [
                'state' => 'open',
                'labels' => $label,
                'per_page' => 100,
            ]);
        } catch (\Throwable $exception) {
            Log::warning('GitHubIssueCreator: open issue lookup unavailable', ['exception' => get_class($exception)]);

            return null;
        }

        if (! $response->successful() || ! is_array($response->json())) {
            Log::error('GitHubIssueCreator: issue lookup failed', [
                'status' => $response->status(),
                'label' => $label,
                'repo' => $repo,
            ]);

            return null;
        }

        $exists = collect($response->json())->contains(
            fn (array $issue): bool => ! array_key_exists('pull_request', $issue),
        );

        return ! $exists && str_contains($response->header('Link') ?? '', 'rel="next"') ? null : $exists;
    }

    /**
     * Create a GitHub issue. Returns the issue URL on success, or null
     * when no token is configured (export should still complete).
     *
     * @param  array<int,string>  $labels
     * @param  array<int,string>|null  $assignees  Null → use config default. [] → no assignees.
     */
    public function create(
        string $title,
        string $body,
        array $labels = [],
        ?array $assignees = null,
    ): ?string {
        $token = config('rumah123.github_token');
        $repo = config('rumah123.github_repo');

        if (empty($token)) {
            Log::warning('GitHubIssueCreator: no GITHUB_TOKEN configured, skipping issue creation', [
                'title' => $title,
                'repo' => $repo,
            ]);

            return null;
        }

        if ($assignees === null) {
            $default = config('rumah123.assignee');
            $assignees = $default ? [$default] : [];
        }

        $assignees = array_values(array_unique(array_map(GitHubIssueAssignee::resolve(...), $assignees)));

        $payload = array_filter([
            'title' => $title,
            'body' => $body,
            'labels' => $labels ?: null,
            'assignees' => $assignees ?: null,
        ], fn ($v) => $v !== null);

        [$request, $endpoint, $destination] = $this->route($repo, $token);
        $response = $request->post($endpoint, $payload);
        $url = $response->json('html_url');
        if ($response->status() !== 201 || ! is_string($url)
            || ! $this->confirmsIssueUrl($destination, $url)) {
            Log::error('GitHubIssueCreator: API call failed', [
                'status' => $response->status(),
                'repo' => $repo,
            ]);

            return null;
        }

        return $url;
    }

    /** @return array{PendingRequest, string, string} */
    private function route(string $repository, string $token): array
    {
        $tracker = PropertyTrackerIdentity::forConfiguredDestination($repository, $token);
        $request = Http::withToken($token)->withHeaders([
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
        ])->connectTimeout(10)->timeout(30);

        return [$tracker ? $request->withoutRedirecting() : $request,
            $tracker?->issuesApi() ?? "https://api.github.com/repos/{$repository}/issues", $tracker?->fullName ?? $repository];
    }

    private function confirmsIssueUrl(string $destination, string $url): bool
    {
        return preg_match('#^https://github\.com/'.preg_quote($destination, '#').'/issues/[1-9][0-9]*$#D', $url) === 1;
    }
}
