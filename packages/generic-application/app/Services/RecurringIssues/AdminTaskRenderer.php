<?php

namespace App\Services\RecurringIssues;

use App\Services\IssueOperations\PropertyTrackerIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
/** Render reminders only: no GitHub writes, money movement or ledger updates. */
class AdminTaskRenderer
{
    use \App\RuntimeConfig\Generated\C_27602869b3b75a8b9edb06a3;
    private ?float $networkStartedAt = null;
    public function __construct(private readonly ?RecurringTaskSource $source = null)
    {
    }
    public function render(array $task, CarbonImmutable $due): array
    {
        if (!$this->eligible($task, $due)) {
            return [];
        }
        $this->networkStartedAt = $this->monotonicTime();
        try {
            return match ($task['kind']) {
                'admin-pat-expiry' => $this->patExpiry($task, $due),
                'admin-drift-alert' => $this->driftAlert($task, $due),
                'daily-work-log' => $this->dailyWorkLog($task, $due),
                'monthly-whatsapp-response-report', 'monthly-marketplace-response-report' => $this->monthlyResponseReport($task, $due),
                'monthly-response-report-review' => $this->monthlyResponseReportReview($task, $due),
                'template' => [$this->payload($task, $due)],
                default => throw new RuntimeException('Unsupported admin task kind: ' . $task['kind']),
            };
        } finally {
            $this->networkStartedAt = null;
        }
    }
    private function dailyWorkLog(array $task, CarbonImmutable $due): array
    {
        $local = $due->setTimezone('Asia/Makassar');
        if (!$local->isWeekday()) {
            return [];
        }
        $previous = $local->isMonday() ? $local->subDays(3) : $local->subDay();
        $reportPeriod = $previous->toDateString();
        if ($local->isMonday()) {
            $reportPeriod .= ' — ' . $local->subDay()->toDateString() . ' (termasuk aktivitas akhir pekan, jika ada)';
        }
        return [$this->payload($task, $due, ['date_key' => $local->toDateString(), 'person' => $task['person'], 'report_period' => $reportPeriod], ['append_daily_section' => true])];
    }
    private function monthlyResponseReport(array $task, CarbonImmutable $due): array
    {
        if (isset($task['starts_at']) && $due->lessThan(CarbonImmutable::parse($task['starts_at']))) {
            return [];
        }
        $month = $due->setTimezone('Asia/Makassar')->startOfMonth();
        $nextMonth = $month->addMonth();
        $period = $month->format('Y-m');
        $reportMonth = $month->locale('id')->translatedFormat('F Y');
        $variables = ['person' => $task['person'], 'report_month' => $reportMonth, 'report_start' => $month->format('Y-m-d'), 'report_end' => $nextMonth->subDay()->format('Y-m-d'), 'report_end_exclusive' => $nextMonth->toIso8601String(), 'report_channel' => $task['kind'] === 'monthly-whatsapp-response-report' ? 'WhatsApp' : 'Facebook Marketplace', 'report_channel_key' => $task['kind'] === 'monthly-whatsapp-response-report' ? 'whatsapp' : 'marketplace', 'report_deadline' => $nextMonth->addDays(3)->endOfDay()->format('Y-m-d\TH:i:sP'), 'deadline_date' => $nextMonth->addDays(3)->locale('id')->translatedFormat('d F Y'), 'ad_date' => $nextMonth->addDays(4)->locale('id')->translatedFormat('d F Y'), 'ad_month' => $nextMonth->locale('id')->translatedFormat('F Y')];
        foreach (['wa' => 'WhatsApp', 'marketplace' => 'Facebook Marketplace'] as $key => $channel) {
            $title = 'Laporan waktu respons ' . $channel . ' — ' . $task['person'] . ' — ' . $reportMonth;
            $variables[$key . '_report_title'] = $title;
            $variables[$key . '_report_url'] = 'https://github.com/' . $task['repository'] . '/issues?q=' . rawurlencode('is:issue in:title "' . $title . '"');
        }
        // November is the first Marketplace period. Preserve the original WA
        // policy when rendering historical reports that predate that rollout.
        $budgetTemplate = $period < '2026-11' ? 'monthly-whatsapp-ad-budget-legacy' : 'monthly-response-ad-budget';
        $budget = $this->payload(array_replace($task, ['body_template' => 'web/' . $budgetTemplate . '.md']), $due, $variables)['body'];
        // The new coaching workflow must not become a retrospective report
        // requirement or an additional advertising-eligibility condition.
        $review = $period < '2026-11' ? '' : $this->payload(array_replace($task, ['body_template' => 'web/monthly-response-quality-review.md']), $due, $variables)['body'];
        // Clarify future submissions without rewriting November's collected
        // reports or adding retrospective evidence/eligibility requirements.
        $submission = $period < '2026-12' ? '' : $this->payload(array_replace($task, ['body_template' => 'web/monthly-response-ai-submission.md']), $due, $variables)['body'];
        $payload = $this->payload($task, $due, $variables + ['ai_submission_terms' => $submission, 'quality_review_terms' => $review, 'ad_budget_terms' => $budget], ['scope' => $period]);
        // Reporting periods are independent: an overdue older month must
        // not suppress the next report. Closed same-month issues still count.
        $payload['guard'] = ['title_prefix' => $payload['title'], 'include_closed' => true];
        return [$payload];
    }
    private function monthlyResponseReportReview(array $task, CarbonImmutable $due): array
    {
        if ($due->lessThan(CarbonImmutable::parse($task['starts_at']))) {
            return [];
        }
        $month = $due->setTimezone('Asia/Makassar')->startOfMonth();
        $reportMonth = $month->locale('id')->translatedFormat('F Y');
        $period = $month->format('Y-m');
        $reports = array_values(array_filter(app(RecurringTaskCatalog::class)->all(), fn(array $report) => $report['repository'] === $task['repository'] && in_array($report['kind'], ['monthly-whatsapp-response-report', 'monthly-marketplace-response-report'], true)));
        if (count($reports) !== 6) {
            throw new RuntimeException('Monthly response review requires exactly six report definitions.');
        }
        // Read all states without search-index delays. A missing report must
        // remain retryable, rather than completing this month with fewer links.
        $issues = app(RecurringGitHubClient::class)->issues($task['repository'], 'all', true);
        $links = [];
        foreach ($reports as $report) {
            $title = str_replace('{{report_month}}', $reportMonth, $report['title']);
            $marker = '<!-- recurring-issue task=' . $report['id'] . ' scope=' . $period . ' occurrence=';
            $matches = array_values(array_filter($issues, fn(array $issue) => $issue['title'] === $title || str_contains($issue['body'] ?? '', $marker)));
            if (count($matches) !== 1) {
                throw new RuntimeException('Waiting for exactly one monthly report: ' . $title . '. Found ' . count($matches) . '.');
            }
            $channel = $report['kind'] === 'monthly-whatsapp-response-report' ? 'WhatsApp' : 'Facebook Marketplace';
            $url = 'https://github.com/' . $task['repository'] . '/issues/' . $matches[0]['number'];
            $links[$report['person']][$channel] = '[' . $channel . '](' . $url . ')';
        }
        if (count($links) !== 3 || array_filter($links, fn(array $channels) => count($channels) !== 2)) {
            throw new RuntimeException('Monthly response review requires both channels for the same three people.');
        }
        $table = "| Penanggung jawab | WhatsApp | Facebook Marketplace |\n|---|---|---|";
        foreach ($links as $person => $channels) {
            $table .= "\n| " . $person . ' | ' . $channels['WhatsApp'] . ' | ' . $channels['Facebook Marketplace'] . ' |';
        }
        $payload = $this->payload($task, $due, ['report_month' => $reportMonth, 'report_links' => $table], ['scope' => $period]);
        // One review per month, even when its predecessor is still open or
        // this month's review has already been closed.
        $payload['guard'] = ['title_prefix' => $payload['title'], 'include_closed' => true];
        return [$payload];
    }
    public function eligible(array $task, CarbonImmutable $due): bool
    {
        if (($task['enabled'] ?? true) === false) {
            return false;
        }
        $local = $due->setTimezone($task['calendar_timezone'] ?? 'Asia/Makassar');
        return match ($task['calendar_guard'] ?? null) {
            null => true,
            'first-day' => $local->day === 1,
            'last-day' => $local->day === $local->daysInMonth,
            'quarter-first-day' => $local->day === 1 && in_array($local->month, [1, 4, 7, 10], true),
            default => throw new RuntimeException('Invalid calendar guard for ' . $task['id']),
        };
    }
    private function payload(array $task, CarbonImmutable $due, array $variables = [], array $overrides = []): array
    {
        $local = $due->setTimezone('Asia/Makassar');
        $variables = array_merge(['date' => $local->format('d F Y'), 'time' => $local->format('H:i'), 'month' => $local->format('F Y'), 'previous_month' => $local->subMonthNoOverflow()->format('F Y'), 'period' => $local->format('Y-m'), 'month_key' => $local->format('Y-m'), 'week' => $local->format('o-\WW'), 'year' => $local->format('Y'), 'assignee' => $task['assignees'][0] ?? '', 'next_monday' => $local->next('Monday')->format('l, d F Y'), 'quarter_period' => $local->format('m/y'), 'utc_date' => $due->utc()->format('Y-m-d')], $variables);
        $replacements = [];
        foreach ($variables as $key => $value) {
            $replacements['{{' . $key . '}}'] = (string) $value;
        }
        $template = ($this->source ?? new RecurringTaskSource())->template($task['body_template']);
        $payload = ['scope' => 'default', 'title' => strtr($task['title'], $replacements), 'body' => trim(strtr($template, $replacements)), 'labels' => $task['labels'], 'assignees' => $task['assignees'], 'guard' => $task['guard'] ?? []];
        return array_replace($payload, $overrides);
    }
    private function patExpiry(array $task, CarbonImmutable $due): array
    {
        $expiry = config('recurring_issues.pat_expiry');
        if (!$expiry) {
            return [];
        }
        if (!is_string($expiry) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiry)) {
            throw new RuntimeException('Invalid recurring issue PAT expiry date.');
        }
        $expiryDate = CarbonImmutable::createFromFormat('!Y-m-d', $expiry, 'Asia/Makassar');
        if (!$expiryDate || $expiryDate->format('Y-m-d') !== $expiry) {
            throw new RuntimeException('Invalid recurring issue PAT expiry date.');
        }
        $days = (int) $due->setTimezone('Asia/Makassar')->startOfDay()->diffInDays($expiryDate, false);
        if ($days > 30) {
            return [];
        }
        $urgency = match (true) {
            $days < 0 => 'EXPIRED',
            $days <= 1 => 'critical',
            $days <= 7 => 'urgent',
            $days <= 14 => 'warning',
            default => 'notice',
        };
        $title = $days < 0 ? '🚨 ADD_TO_PROJECT_PAT EXPIRED ' . -$days . ' days ago — auto-add to project is broken' : "⏰ ADD_TO_PROJECT_PAT expires in {$days} days ({$urgency})";
        return [$this->payload($task, $due, ['expiry' => $expiry, 'days_remaining' => $days, 'urgency' => $urgency], ['title' => $title, 'labels' => ['pat-expiry', $urgency]])];
    }
    private function driftAlert(array $task, CarbonImmutable $due): array
    {
        if (config('issue_operations.enabled')) {
            // Issue operations now belong to the web. Missing retired callers
            // and old per-repo Project secrets are no longer repair targets.
            $findings = [];
            $repositories = collect($this->driftRepositories())->filter(fn($repository) => ($repository['archived'] ?? null) === false && ($repository['has_issues'] ?? null) === true)->pluck('full_name');
            if ($repositories->isEmpty()) {
                throw new RuntimeException('No active issue-enabled Ditrois repositories are visible.');
            }
            foreach ($repositories as $name) {
                if (!is_string($name) || !preg_match('/^ditrois\/[A-Za-z0-9_.-]+$/D', $name)) {
                    throw new RuntimeException('Invalid Ditrois repository.');
                }
            }
            if ($repositories->map(fn($name) => strtolower($name))->duplicates()->isNotEmpty()) {
                throw new RuntimeException('Duplicate Ditrois repository.');
            }
            foreach ($repositories as $repository) {
                $data = $this->github($this->driftRepositoryPath($repository) . '/actions/variables', ['per_page' => 100], false, true)->json();
                if (!is_array($data['variables'] ?? null) || ($data['total_count'] ?? null) !== count($data['variables']) || $data['total_count'] > 100) {
                    throw new RuntimeException('Issue operations ownership snapshot is incomplete.');
                }
                $owner = collect($data['variables'])->firstWhere('name', 'ISSUE_AUTOMATION_OWNER');
                if ($owner !== null && ($owner['value'] ?? null) !== 'property-web') {
                    $findings[] = '- [ ] ' . $repository . ': ISSUE_AUTOMATION_OWNER bukan property-web; repo ini dilewati oleh operasi web.';
                }
            }
            return $findings === [] ? [] : [$this->payload($task, $due, ['findings' => implode("\n", $findings)])];
        }
        $canonical = $this->github(\App\Support\RuntimePolicy::text('extension.texts.T_17d7f58ad2314e4e0bf177d4'), ['ref' => 'main'], false, true)->json();
        $canonicalContent = $this->decodeFile($canonical);
        $intakeContent = null;
        $findings = [];
        $repositories = $this->driftRepositories();
        $expected = config('recurring_issues.drift_expected_repositories');
        if (!is_array($expected) || $expected === []) {
            throw new RuntimeException('Drift audit expected repository inventory is missing.');
        }
        foreach ($expected as $fullName) {
            if (!is_string($fullName) || !preg_match('/^ditrois\/[A-Za-z0-9_.-]+$/', $fullName)) {
                throw new RuntimeException('Drift audit expected repository inventory is invalid.');
            }
        }
        $expected = array_map('strtolower', $expected);
        $visible = array_map(fn($name) => strtolower(RecurringGitHubClient::historyRepository($name)), array_column($repositories, 'full_name'));
        $rename = config('recurring_issues.drift_private_repository_rename');
        if (in_array($rename['after'], $expected, true)) {
            // The old name will later identify the public code repository.
            // Only the original private repository can fulfill this entry.
            $visible = array_diff($visible, [$rename['after']]);
            $tracker = array_filter($repositories, fn($repo) => ($repo['id'] ?? null) === $rename['repository_id'] && ($repo['private'] ?? null) === true && ($repo['archived'] ?? null) === false && in_array(strtolower($repo['full_name'] ?? ''), [$rename['before'], $rename['after']], true));
            if (count($tracker) === 1) {
                $visible[] = $rename['after'];
            }
        }
        $missing = array_diff($expected, $visible);
        if ($missing !== []) {
            throw new RuntimeException('Drift audit repository visibility is incomplete: ' . implode(', ', $missing) . '. Check token access and the expected inventory; no all-clear can be reported.');
        }
        foreach ($repositories as $repository) {
            if ($repository['archived'] || $repository['name'] === '.github') {
                continue;
            }
            $fullName = $repository['full_name'];
            $expectedContent = $canonicalContent;
            if (in_array(strtolower(RecurringGitHubClient::historyRepository($fullName)), self::INTAKE_REPOSITORIES, true)) {
                $intakeContent ??= $this->decodeFile($this->github(\App\Support\RuntimePolicy::text('extension.texts.T_0fdb7e2b8c8be21ba18b91aa'), ['ref' => 'main'], false, true)->json());
                $expectedContent = $intakeContent;
            }
            $repoPath = $this->driftRepositoryPath($fullName);
            $caller = $this->github($repoPath . '/contents/.github/workflows/add-to-project.yml', [], true, true);
            if ($caller->status() === 404) {
                $findings[] = '- [ ] ' . $fullName . ': add-to-project caller belum ada.';
            } elseif ($this->decodeFile($caller->json()) !== $expectedContent) {
                $findings[] = '- [ ] ' . $fullName . ': add-to-project caller berbeda dari canonical.';
            }
            $secrets = $this->pages($repoPath . '/actions/secrets', 'secrets', true);
            if (!in_array('ADD_TO_PROJECT_PAT', array_column($secrets, 'name'), true)) {
                $findings[] = '- [ ] ' . $fullName . ': secret ADD_TO_PROJECT_PAT belum ada.';
            }
        }
        if ($findings === []) {
            return [];
        }
        return [$this->payload($task, $due, ['findings' => implode("\n", $findings)])];
    }
    private function driftRepositories(): array
    {
        $repositories = $this->pages(\App\Support\RuntimePolicy::text('extension.texts.T_35396798a8fe7996448a41b8'), 'repositories', true);
        if (!PropertyTrackerIdentity::routingEnabled()) {
            return $repositories;
        }
        $tracker = PropertyTrackerIdentity::verifyMetadata($this->github('repositories/' . PropertyTrackerIdentity::REPOSITORY_ID, [], false, true)->json());
        $matched = 0;
        $approved = [];
        foreach ($repositories as $repo) {
            if (($repo['id'] ?? null) === PropertyTrackerIdentity::REPOSITORY_ID) {
                if (PropertyTrackerIdentity::verifyMetadata($repo)->fullName !== $tracker->fullName) {
                    throw new RuntimeException('Private Property tracker changed during inventory verification.');
                }
                $matched++;
            } elseif (PropertyTrackerIdentity::isTrackerName((string) ($repo['full_name'] ?? ''))) {
                if ($tracker->fullName !== PropertyTrackerIdentity::RENAMED_REPOSITORY || ($repo['full_name'] ?? null) !== PropertyTrackerIdentity::LEGACY_REPOSITORY || ($repo['private'] ?? null) !== false || ($repo['visibility'] ?? null) !== 'public') {
                    throw new RuntimeException('Unexpected Property repository in issue inventory.');
                }
                continue;
            }
            $approved[] = $repo;
        }
        if ($matched !== 1) {
            throw new RuntimeException('Private Property tracker missing or duplicated in issue inventory.');
        }
        return $approved;
    }
    private function driftRepositoryPath(string $name): string
    {
        return PropertyTrackerIdentity::routingEnabled() && PropertyTrackerIdentity::isTrackerName($name) ? 'repositories/' . PropertyTrackerIdentity::REPOSITORY_ID : 'repos/' . $name;
    }
    private function decodeFile(array $data): string
    {
        if (($data['encoding'] ?? null) !== 'base64' || !isset($data['content'])) {
            throw new RuntimeException('GitHub file response is invalid.');
        }
        $decoded = base64_decode(preg_replace('/\s+/', '', $data['content']), true);
        if ($decoded === false) {
            throw new RuntimeException('GitHub file content cannot be decoded.');
        }
        return $decoded;
    }
    private function pages(string $path, string $key, bool $drift = false): array
    {
        $items = [];
        for ($page = 1; $page <= 100; $page++) {
            $data = $this->github($path, ['per_page' => 100, 'page' => $page], false, $drift)->json();
            $batch = array_is_list($data) ? $data : $data[$key] ?? null;
            if (!is_array($batch)) {
                throw new RuntimeException('Invalid GitHub paginated response for ' . $path);
            }
            array_push($items, ...$batch);
            if (count($batch) < 100) {
                return $items;
            }
        }
        throw new RuntimeException('GitHub pagination exceeded safety limit; no issue can be safely rendered.');
    }
    private function github(string $path, array $query = [], bool $allowMissing = false, bool $drift = false): Response
    {
        $remaining = 120 - ($this->monotonicTime() - $this->networkStartedAt);
        if ($this->networkStartedAt === null || $remaining < 1) {
            throw new RuntimeException('Admin renderer exceeded the 120-second network deadline; no issue can be safely rendered.');
        }
        $token = trim((string) ($drift ? config('issue_operations.enabled') ? config('issue_operations.github_token') : (config('recurring_issues.drift_token') ?: config('recurring_issues.github_token')) : config('recurring_issues.github_token')));
        if ($token === '') {
            throw new RuntimeException('Recurring issue GitHub token is not configured.');
        }
        $request = Http::withToken($token)->acceptJson()->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])->connectTimeout(10)->timeout(min(30, $remaining));
        $fixedTracker = str_starts_with($path . '/', 'repositories/' . PropertyTrackerIdentity::REPOSITORY_ID . '/');
        $response = ($fixedTracker ? $request->withoutRedirecting() : $request)->get('https://api.github.com/' . $path, $query);
        if ($allowMissing && $response->status() === 404) {
            return $response;
        }
        if ($fixedTracker && !$response->successful()) {
            throw new RuntimeException('Property tracker lookup failed (HTTP ' . $response->status() . ').');
        }
        $response->throw();
        return $response;
    }
    protected function monotonicTime(): float
    {
        return hrtime(true) / 1000000000;
    }
}
