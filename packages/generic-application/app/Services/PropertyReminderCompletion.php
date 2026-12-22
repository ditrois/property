<?php

namespace App\Services;

use App\Models\Property;
use App\Models\PropertyStatusReminderIssue;
use App\Services\IssueOperations\PropertyTrackerIdentity;
use App\Services\RecurringIssues\RecurringGitHubClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
/** Durable, immutable issue membership; GitHub failure never undoes a dashboard confirmation. */
class PropertyReminderCompletion
{
    private const REPOSITORY = PropertyTrackerIdentity::LEGACY_REPOSITORY;
    private RecurringGitHubClient $github;
    public function __construct()
    {
        $this->github = new RecurringGitHubClient(config('rumah123.github_token'));
    }
    public function register(string $url, array $members, Carbon $warnedAt): PropertyStatusReminderIssue
    {
        $this->number($url);
        if ($members === [] || count(array_unique(array_column($members, 'property_id'))) !== count($members)) {
            throw new RuntimeException('Incomplete or duplicate reminder membership.');
        }
        return $this->existing($url) ?? PropertyStatusReminderIssue::firstOrCreate(['issue_url' => $url], ['members' => $members, 'warned_at' => $warnedAt->copy()->timezone(config('app.timezone'))]);
    }
    /** Existing notices are only a candidate list: the GitHub body proves the FULL membership. */
    public function inspect(string $url, bool $dryRun = false): string
    {
        $number = $this->number($url);
        $record = $this->existing($url);
        if ($record && in_array($record->status, ['closed', 'external_closed'], true)) {
            return $record->status;
        }
        $issue = null;
        if (!$record) {
            $issue = $this->github->issue(self::REPOSITORY, $number);
            $this->validateIssue($issue, $url);
            if ($issue['state'] === 'closed') {
                if (!$dryRun) {
                    PropertyStatusReminderIssue::firstOrCreate(['issue_url' => $url], ['members' => [], 'warned_at' => Carbon::parse($issue['created_at'])->timezone(config('app.timezone')), 'status' => 'external_closed', 'closed_at' => now()]);
                }
                return 'external_closed';
            }
            [$members, $url] = $this->recoverMembers($url, $issue);
            $warnedAt = Carbon::parse($issue['created_at']);
            $record = $dryRun ? new PropertyStatusReminderIssue(['issue_url' => $url, 'members' => $members, 'warned_at' => $warnedAt->copy()->timezone(config('app.timezone'))]) : $this->register($url, $members, $warnedAt);
        }
        $proofs = [];
        foreach ($record->members as $member) {
            $property = Property::find($member['property_id']);
            if (!$property) {
                return 'waiting';
            }
            $proof = $property->statusConfirmations()->where('confirmed_at', '>', $member['status_basis_at'])->where('confirmed_at', '>=', $record->warned_at)->where('confirmed_at', '<=', now())->orderBy('confirmed_at')->orderBy('id')->get()->first(fn($proof) => in_array($proof->confirmed_status, ['Sold', 'Cancel'], true) || $proof->confirmed_status === 'Published' && count($proof->photos ?? []) > 0);
            if (!$proof) {
                return 'waiting';
            }
            $proofs[] = [$property, $proof];
        }
        $issue ??= $this->github->issue(self::REPOSITORY, $number);
        $this->validateIssue($issue, $url);
        if ($issue['state'] === 'closed') {
            if (!$dryRun) {
                $record->update(['status' => 'external_closed', 'closed_at' => now(), 'last_error' => null]);
            }
            return 'external_closed';
        }
        $expected = array_column($record->members, 'marker');
        sort($expected);
        if ($this->markers($issue['body']) !== $expected) {
            throw new RuntimeException('Issue membership changed; closure blocked for review.');
        }
        if ($dryRun) {
            return 'would_close';
        }
        // Keep the immutable stored URL in old comment fingerprints.
        $marker = '<!-- property-status-reminder-completed:' . hash('sha256', $record->issue_url . '|' . implode('|', $expected)) . ' -->';
        $lines = collect($proofs)->map(function ($pair) {
            [$property, $proof] = $pair;
            $url = route('filament.dashboard.resources.properties.view', ['record' => $property]);
            // Only ID, status and timestamp are public; private evidence paths never leave the app.
            return '- [Properti #' . $property->id . '](' . $url . ') — ' . $proof->confirmed_status . ' — ' . $proof->confirmed_at->copy()->timezone('Asia/Makassar')->format('d-m-Y H:i:s') . ' WITA.';
        })->implode("\n");
        $body = 'Selesai: Seluruh ' . count($proofs) . " properti dalam issue ini sudah dikonfirmasi melalui dashboard.\n\n" . $lines . "\n\nTindak lanjut: Tidak ada.\n\n" . $marker;
        $comments = $this->github->comments(self::REPOSITORY, $number);
        $comment = collect($comments)->first(fn($comment) => ($comment['body'] ?? '') === $body && ($comment['user']['type'] ?? '') === 'User' && ($comment['user']['login'] ?? '') === ($issue['user']['login'] ?? null));
        if (!$comment && $record->comment_attempted_at) {
            $record->update(['status' => 'needs_reconciliation', 'last_error' => 'Previous comment POST uncertain; no duplicate posted.']);
            return 'needs_reconciliation';
        }
        if (!$comment) {
            $record->update(['comment_attempted_at' => now()]);
            $commentUrl = $this->github->comment(self::REPOSITORY, $number, $body);
        } else {
            $commentUrl = $comment['html_url'];
        }
        $record->update(['comment_url' => $commentUrl]);
        // Re-read before PATCH so a human Not planned closure is respected.
        $latest = $this->github->issue(self::REPOSITORY, $number);
        $this->validateIssue($latest, $url);
        if ($latest['state'] === 'closed') {
            $record->update(['status' => 'external_closed', 'closed_at' => now(), 'last_error' => null]);
            return 'external_closed';
        }
        if ($this->markers($latest['body']) !== $expected) {
            throw new RuntimeException('Issue membership changed before closure.');
        }
        $this->github->complete(self::REPOSITORY, $number);
        $record->update(['status' => 'closed', 'closed_at' => now(), 'last_error' => null]);
        return 'closed';
    }
    private function recoverMembers(string $url, array $issue): array
    {
        $members = [];
        $originalUrls = [];
        $aliases = PropertyTrackerIdentity::storedAliases($url, self::REPOSITORY);
        foreach ($this->markers($issue['body']) as $marker) {
            preg_match('/property-status-reminder:([0-9]+):/', $marker, $match);
            $id = (int) $match[1];
            $notices = DB::table('property_status_expiry_notices')->where('property_id', $id)->whereIn('issue_url', $aliases)->get();
            if ($notices->count() !== 1) {
                throw new RuntimeException('Original member missing from notice ledger; manual reconciliation required.');
            }
            $notice = $notices->first();
            $originalUrls[$notice->issue_url] = true;
            $basis = Carbon::parse($notice->status_basis_at);
            $valid = false;
            foreach ([7, 14, 30] as $threshold) {
                $identity = 'overdue-v1|' . $basis->toDateTimeString() . '|' . $basis->copy()->addDays($threshold + 30)->toDateTimeString();
                if ($marker === '<!-- property-status-reminder:' . $id . ':' . hash('sha256', $identity) . ' -->') {
                    $valid = true;
                }
            }
            if (!$valid || !Carbon::parse($notice->warned_at)->eq(Carbon::parse($issue['created_at']))) {
                throw new RuntimeException('Original reminder basis does not match its marker and creation clock.');
            }
            $members[] = ['property_id' => $id, 'status_basis_at' => $basis->toDateTimeString(), 'marker' => $marker];
        }
        if (count($originalUrls) !== 1) {
            throw new RuntimeException('Conflicting historical reminder URLs; reconcile before closure.');
        }
        return [$members, array_key_first($originalUrls)];
    }
    private function markers(string $body): array
    {
        preg_match_all('/<!-- property-status-reminder:([1-9][0-9]*):[a-f0-9]{64} -->/', $body, $matches);
        if ($matches[0] === [] || count(array_unique($matches[1])) !== count($matches[1]) || substr_count($body, '<!-- property-status-reminder:') !== count($matches[0])) {
            throw new RuntimeException('Missing, malformed or duplicate issue membership markers.');
        }
        sort($matches[0]);
        return $matches[0];
    }
    private function validateIssue(array $issue, string $url): void
    {
        if (($issue['html_url'] ?? '') !== $this->github->issueUrl(self::REPOSITORY, $this->number($url)) || !is_string($issue['body'] ?? null) || !is_string($issue['created_at'] ?? null) || !collect($issue['labels'] ?? [])->contains(fn($label) => ($label['name'] ?? '') === 'property-status-reminder')) {
            throw new RuntimeException('Not a verified property-status reminder.');
        }
    }
    private function existing(string $url): ?PropertyStatusReminderIssue
    {
        $records = PropertyStatusReminderIssue::whereIn('issue_url', PropertyTrackerIdentity::storedAliases($url, self::REPOSITORY))->get();
        if ($records->count() > 1) {
            throw new RuntimeException('Conflicting reminder records across tracker aliases; closure blocked.');
        }
        return $records->first();
    }
    private function number(string $url): int
    {
        if (RecurringGitHubClient::historyRepository((string) config('rumah123.github_repo')) !== self::REPOSITORY) {
            throw new RuntimeException(\App\Support\RuntimePolicy::text('extension.texts.T_d8df373c3a29357726b42033'));
        }
        return PropertyTrackerIdentity::storedNumber($url, self::REPOSITORY) ?? throw new RuntimeException(\App\Support\RuntimePolicy::text('extension.texts.T_d8df373c3a29357726b42033'));
    }
}
