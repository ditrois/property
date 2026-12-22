<?php

namespace App\Services;

use App\Exceptions\BufferQuotaPaused;
use App\Models\BufferAccount;
use App\Models\LokerGianyarListing;
use App\Services\ReadyVideos\VideoEligibility;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Buffer GraphQL Publish API wrapper (api.buffer.com/graphql).
 *
 * Auth: `Authorization: Bearer <personal-key>`. Personal Keys are created in
 * Buffer's web UI at publish.buffer.com/settings/api?tab=personal-keys —
 * NOT the legacy v1 REST API (api.bufferapp.com/1), which no longer accepts
 * these tokens and will hang indefinitely.
 *
 * Three operations:
 *   - authenticate()  — Tes Koneksi: returns the account's id, email, and
 *                       current organization. Throws on bad token.
 *   - listChannels()  — Returns the channels (formerly "profiles") in the
 *                       account's current organization. Requires the org id
 *                       cached on the BufferAccount; falls back to a fresh
 *                       authenticate() call if missing.
 *   - createPost()    — Schedule or post one update. GraphQL takes ONE
 *                       channelId per mutation (v1 batched profiles), so
 *                       callers loop over their selected channel_ids.
 */
class BufferService
{
    private bool $lastRequestRetried = false;

    private bool $quotaProbe = false;

    private bool $singleAttemptWrite = false;

    /**
     * Backoff before each retry of a transient upstream failure, in ms. The
     * array length sets the retry count, so this is three attempts total.
     */
    private const RETRY_BACKOFF_MS = [2000, 5000];

    /**
     * Attempts allowed for an HTTP 401.
     *
     * Buffer's gateway answers `UNAUTHENTICATED` when it cannot reach its own
     * auth service. On 2026-08-15 one account got a 504 on attempt 1 and a 401
     * on attempt 2 sixty-six seconds later (issues #1068, #1069) — the token
     * was fine. One extra attempt absorbs that, while still letting a genuinely
     * revoked token surface immediately instead of after the full backoff.
     */
    private const UNAUTHENTICATED_ATTEMPTS = 2;

    public function __construct(
        private string $endpoint = 'https://api.buffer.com/graphql',
    ) {}

    /**
     * Verify the token and return the authenticated account record. Used by
     * the "Tes Koneksi" hint action; also called transparently by
     * listChannels() when the account's organization_id hasn't been cached
     * yet.
     *
     * @return array{id:string,email:?string,organization_id:string,organization_name:?string}
     *
     * @throws \RuntimeException on non-2xx or GraphQL error payload
     */
    public function authenticate(BufferAccount $account, bool $quotaProbe = false): array
    {
        if ($quotaProbe) {
            if (! app(BufferRateLimit::class)->canProbeMetadata($account)) {
                throw new BufferQuotaPaused('Metadata probe hanya untuk reset kuota yang tidak diketahui; tidak boleh melewati cooldown aktif.');
            }
            if (! Cache::add('buffer-quota-probe:'.app(BufferRateLimit::class)->scopeKey($account), true, now()->addMinutes(15))) {
                throw new BufferQuotaPaused('Probe metadata sudah dilakukan; tunggu setidaknya 15 menit.');
            }
            $this->quotaProbe = true;
            try {
                return $this->authenticate($account);
            } finally {
                $this->quotaProbe = false;
            }
        }
        // Personal keys expose `account.organizations` (a list) — NOT the
        // undocumented `account.currentOrganization`, which Buffer's auth
        // layer returns FORBIDDEN for on the personal-key API surface even
        // with a valid org-owner token. We take the first organization; the
        // overwhelming majority of accounts belong to exactly one.
        $data = $this->graphql($account, '
            query {
                account {
                    id
                    email
                    organizations { id name }
                }
            }
        ');

        $acc = $data['account'] ?? null;
        if (! $acc) {
            throw new \RuntimeException('Buffer returned no account data.');
        }

        $org = $acc['organizations'][0] ?? null;
        if (! $org || ! ($org['id'] ?? null)) {
            throw new \RuntimeException(
                'Buffer account has no organization. Open publish.buffer.com first.',
            );
        }

        return [
            'id' => (string) $acc['id'],
            'email' => $acc['email'] ?? null,
            'organization_id' => (string) $org['id'],
            'organization_name' => $org['name'] ?? null,
        ];
    }

    /**
     * Fetch all channels (Buffer's term for "profiles") in the account's
     * organization. If the organization_id isn't cached on the account, this
     * makes a free authenticate() call to discover it first.
     *
     * @return array<int, array{id:string,name:string,service:string,displayName:?string,isDisconnected:bool}>
     */
    public function listChannels(BufferAccount $account): array
    {
        $orgId = $account->organization_id;
        if (! $orgId) {
            $orgId = $this->authenticate($account)['organization_id'];
        }

        $data = $this->graphql($account, '
            query ($orgId: OrganizationId!) {
                channels(input: { organizationId: $orgId }) {
                    id
                    name
                    service
                    displayName
                    isDisconnected
                }
            }
        ', ['orgId' => $orgId]);

        $rows = $data['channels'] ?? [];
        $out = [];
        foreach ($rows as $row) {
            if (! ($row['id'] ?? null)) {
                continue;
            }
            $out[] = [
                'id' => (string) $row['id'],
                'name' => (string) ($row['name'] ?? ''),
                'service' => (string) ($row['service'] ?? ''),
                'displayName' => $row['displayName'] ?? null,
                'isDisconnected' => (bool) ($row['isDisconnected'] ?? false),
            ];
        }

        return $out;
    }

    /**
     * Create one post on one channel. Returns the new Post id from Buffer.
     *
     * @param  string  $channelId  Buffer Channel ID (single channel — GraphQL
     *                             does not batch like v1 REST did)
     * @param  string  $text  Post body
     * @param  ?string  $videoUrl  Publicly fetchable video URL
     * @param  ?string  $thumbnailUrl  Optional poster image URL
     * @param  bool  $now  shareNow if true, else addToQueue
     * @param  ?string  $channelService  Buffer channel service name (e.g.
     *                                   "instagram", "facebook", "youtube").
     *                                   When provided, service-specific
     *                                   `metadata` is attached — Instagram and
     *                                   Facebook **require** `type=reel` for
     *                                   vertical videos or createPost fails.
     * @param  ?string  $locationTag  Optional plain-text location name that
     *                                gets attached to Instagram posts as
     *                                metadata.instagram.geolocation.text.
     *                                Ignored for non-Instagram channels.
     * @return string Buffer's Post id
     */
    public function createPost(
        BufferAccount $account,
        string $channelId,
        string $text,
        ?string $videoUrl = null,
        ?string $thumbnailUrl = null,
        bool $now = false,
        ?string $channelService = null,
        ?string $locationTag = null,
    ): string {
        $this->assertContentMode($account, []);
        $input = $this->buildCreatePostInput([
            'channelId' => $channelId,
            'text' => $text,
            'videoUrl' => $videoUrl,
            'thumbnailUrl' => $thumbnailUrl,
            'now' => $now,
            'channelService' => $channelService,
            'locationTag' => $locationTag,
        ]);

        // Buffer's createPost mutation returns a UNION (PostActionPayload).
        // Per the docs (developers.buffer.com/examples/create-text-post.html)
        // the documented variants are:
        //
        //   PostActionSuccess { post { id, text, assets { id, mimeType } } }
        //   MutationError     { message }
        //
        // Empirically Buffer also returns `UnexpectedError { message }` for
        // things like "Video URL is not accessible: HTTP 403 Forbidden", so
        // we select that variant too and surface the message cleanly instead
        // of letting it fall through to the JSON-blob "no id" branch.
        $retention = app(BufferGeneratedVideoRetention::class);
        $receipts = $retention->begin($account, [['channelId' => $channelId, 'videoUrl' => $videoUrl]]);
        $data = $this->graphql($account, '
            mutation ($input: CreatePostInput!) {
                createPost(input: $input) {
                    __typename
                    ... on PostActionSuccess { post { id } }
                    ... on MutationError { message }
                    ... on UnexpectedError { message }
                }
            }
        ', ['input' => $input]);

        $payload = $data['createPost'] ?? [];

        // Error variants — surface Buffer's own message verbatim.
        $typename = $payload['__typename'] ?? null;
        if ($typename === 'MutationError' || $typename === 'UnexpectedError') {
            throw new \RuntimeException(
                'Buffer createPost failed: '.($payload['message'] ?? 'unknown error'),
            );
        }

        $id = $payload['post']['id'] ?? null;
        if (! $id) {
            throw new \RuntimeException('Buffer createPost returned no id: '.json_encode($data));
        }

        $retention->accepted($receipts, [['postId' => (string) $id]], $this->lastRequestRetried);

        return (string) $id;
    }

    /** Single-attempt non-idempotent write. A missing answer must never trigger resend. */
    public function createReadyVideoPost(BufferAccount $account, string $channelId, string $text, string $videoUrl, string $service, ?string $thumbnailUrl = null): string
    {
        $current = $account->fresh();
        if (! $current || ! app(VideoEligibility::class)->regularAccount($current)
            || ! in_array($channelId, $current->getSelectedChannelIds(), true)) {
            throw new \DomainException('Akun/channel berubah sebelum pengiriman.');
        }
        if ($this->truncateForService($text, $service) !== $text) {
            throw new \DomainException('Caption terlalu panjang untuk channel ini; perpendek sebelum aktivasi.');
        }
        $previous = $this->singleAttemptWrite;
        $this->singleAttemptWrite = true;
        try {
            return $this->createPost($account, $channelId, $text, $videoUrl, thumbnailUrl: $thumbnailUrl, now: true, channelService: $service);
        } finally {
            $this->singleAttemptWrite = $previous;
        }
    }

    /** Metadata needed to distinguish automatic publishing from notification-only channels. */
    public function readyVideoChannels(BufferAccount $account): array
    {
        $orgId = $account->organization_id ?: $this->authenticate($account)['organization_id'];

        return $this->graphql($account, '
            query ($orgId: OrganizationId!) {
                channels(input: { organizationId: $orgId }) {
                    id name displayName service type isDisconnected
                }
            }
        ', ['orgId' => $orgId])['channels'] ?? [];
    }

    public function validateReadyVideoCaption(string $text, string $service): void
    {
        if (trim($text) === '' || $this->truncateForService($text, $service) !== $text) {
            throw new \DomainException('Caption kosong atau terlalu panjang untuk '.$service.'.');
        }
    }

    /**
     * Post to N channels in a single HTTP request via GraphQL aliased
     * mutations. Buffer's rate limit counts HTTP requests (not operations
     * inside the document), so 5 channels = 1 request instead of 5.
     *
     * Per-channel results are returned in the same order as $posts. Each
     * entry has `postId` set on success, or `error` set on failure. Buffer
     * processes the document atomically as one request, but each aliased
     * operation can individually succeed or fail — partial success is fine.
     *
     * @param  array<int, array{
     *     channelId: string,
     *     text: string,
     *     videoUrl?: ?string,
     *     imageUrl?: ?string,
     *     thumbnailUrl?: ?string,
     *     now?: bool,
     *     channelService?: ?string,
     *     locationTag?: ?string,
     * }>  $posts
     * @return array<int, array{channelId: string, postId: ?string, error: ?string, confirmedFailure?: bool}>
     */
    public function createPostBatch(BufferAccount $account, array $posts, bool $manualLokerTest = false, bool $manualAuctionTest = false): array
    {
        if (empty($posts)) {
            return [];
        }

        $this->assertContentMode($account, $posts, $manualLokerTest);

        $varDefs = [];
        $aliases = [];
        $variables = [];
        foreach (array_values($posts) as $i => $post) {
            $varName = "input{$i}";
            $varDefs[] = "\${$varName}: CreatePostInput!";
            $aliases[] = "p{$i}: createPost(input: \${$varName}) {
                    __typename
                    ... on PostActionSuccess { post { id } }
                    ... on MutationError { message }
                    ... on UnexpectedError { message }
                }";
            $variables[$varName] = $this->buildCreatePostInput($post);
        }

        $query = 'mutation Batch('.implode(', ', $varDefs).") {\n"
            .implode("\n", $aliases)
            ."\n}";

        // Allow a generous per-channel budget — Buffer validates each video
        // URL serially in a batched document. 30s blows up at 3+ channels
        // because each validation round-trips to S3.
        $timeout = 45 + (30 * count($posts));
        $previous = $this->singleAttemptWrite;
        $this->singleAttemptWrite = $manualAuctionTest || isset($posts[0]['lokerGianyarListingId']);
        try {
            $retention = app(BufferGeneratedVideoRetention::class);
            $receipts = $retention->begin($account, $posts);
            $data = $this->graphql($account, $query, $variables, timeout: $this->singleAttemptWrite ? min(120, $timeout) : $timeout);
        } finally {
            $this->singleAttemptWrite = $previous;
        }

        $results = [];
        foreach (array_values($posts) as $i => $post) {
            $payload = $data["p{$i}"] ?? [];
            $typename = $payload['__typename'] ?? null;
            if ($typename === 'PostActionSuccess') {
                $id = $payload['post']['id'] ?? null;
                $results[] = [
                    'channelId' => (string) $post['channelId'],
                    'postId' => $id ? (string) $id : null,
                    'error' => $id ? null : 'no id in response',
                ];

                continue;
            }
            if ($typename === 'MutationError' || $typename === 'UnexpectedError') {
                $results[] = [
                    'channelId' => (string) $post['channelId'],
                    'postId' => null,
                    'error' => (string) ($payload['message'] ?? 'unknown error'),
                    ...($manualAuctionTest && $typename === 'MutationError' ? ['confirmedFailure' => true] : []),
                ];

                continue;
            }
            // No matching alias in the response — Buffer rejected the whole
            // document at parse time (validation error), or we hit a
            // complexity limit. The graphql() call should have already
            // thrown on errors[], so this path means an unexpected shape.
            $results[] = [
                'channelId' => (string) $post['channelId'],
                'postId' => null,
                'error' => 'unexpected response shape: '.json_encode($payload),
            ];
        }

        $retention->accepted($receipts, $results, $this->lastRequestRetried);

        return $results;
    }

    /**
     * Delete a scheduled or already-sent Buffer post.
     *
     * Buffer exposes the same deletePost mutation for both states. Callers
     * retain the local ledger row and record the deletion result there, so a
     * cleanup can be retried without losing the upstream post id.
     */
    public function deletePost(BufferAccount $account, string $postId): void
    {
        $data = $this->graphql($account, '
            mutation ($input: DeletePostInput!) {
                deletePost(input: $input) {
                    __typename
                    ... on VoidMutationError { message }
                }
            }
        ', ['input' => ['id' => $postId]]);

        $payload = $data['deletePost'] ?? [];
        if (($payload['__typename'] ?? null) === 'DeletePostSuccess') {
            return;
        }

        throw new \RuntimeException(
            'Buffer deletePost failed: '.($payload['message'] ?? json_encode($payload)),
        );
    }

    /**
     * Fetch the state and destination URL of a Buffer post before cleanup.
     *
     * Buffer cannot delete a post after it has been sent. Sent posts must be
     * removed on the destination network, so cleanup callers need the native
     * URL and allowed actions instead of blindly retrying deletePost forever.
     *
     * @return array{
     *     id:string,
     *     status:string,
     *     channelId:string,
     *     channelService:string,
     *     externalLink:?string,
     *     allowedActions:array<int,string>,
     *     sentAt:?string,
     *     channel:array{id:string,name:string,displayName:?string,externalLink:?string,service:string}
     * }
     */
    public function getPost(BufferAccount $account, string $postId): array
    {
        return $this->getPosts($account, [$postId])[$postId];
    }

    /**
     * Fetch several posts in bounded GraphQL requests. Buffer applies its rate
     * limit per HTTP request, while GraphQL Armor rejects documents with too
     * many aliases. Ten posts per request stays below that ceiling without
     * returning to one request per post.
     *
     * @param  array<int, string>  $postIds
     * @return array<string, array<string, mixed>> keyed by Buffer post id
     */
    public function getPosts(BufferAccount $account, array $postIds): array
    {
        $postIds = array_values(array_unique(array_map('strval', $postIds)));
        if ($postIds === []) {
            return [];
        }

        $posts = [];
        foreach (array_chunk($postIds, 10) as $chunk) {
            $variables = [];
            $queries = [];
            foreach ($chunk as $index => $postId) {
                $variable = count($chunk) === 1 ? 'input' : 'input'.$index;
                // Buffer's PostInput currently accepts only the post id. The
                // organization is inferred from the authenticated access token.
                $variables[$variable] = ['id' => $postId];
                $queries[] = 'post'.$index.': post(input: $'.$variable.') {
                    id
                    status
                    channelId
                    channelService
                    externalLink
                    allowedActions
                    sentAt
                    updatedAt
                    channel {
                        id
                        name
                        displayName
                        externalLink
                        service
                    }
                }';
            }

            $definitions = collect(array_keys($variables))
                ->map(fn (string $name): string => '$'.$name.': PostInput!')
                ->implode(', ');
            $data = $this->graphql(
                $account,
                'query ('.$definitions.') {'.implode("\n", $queries).'}',
                $variables,
            );

            foreach ($chunk as $index => $postId) {
                // `post` fallback preserves the response shape of getPost()
                // while batched queries use generated aliases.
                $post = $data['post'.$index] ?? (count($chunk) === 1 ? ($data['post'] ?? null) : null);
                if (! is_array($post) || ! ($post['id'] ?? null)) {
                    throw new \RuntimeException('Buffer returned no post data for '.$postId.'.');
                }
                $posts[(string) $post['id']] = $post;
            }
        }

        return $posts;
    }

    /** Recheck the account mode and vacancy lifetime at the final write boundary. */
    private function assertContentMode(BufferAccount $account, array $posts, bool $manualLokerTest = false): void
    {
        $current = $account->exists ? $account->fresh() : $account;
        if (! $current) {
            throw new \RuntimeException('Buffer account no longer exists.');
        }
        $lokerPosts = array_filter($posts, fn ($post) => isset($post['lokerGianyarListingId']));
        if ($current->promote_loker_gianyar) {
            if ((! $manualLokerTest && ! $current->is_active) || $posts === [] || count($lokerPosts) !== count($posts)) {
                throw new \RuntimeException('Loker Gianyar-only account cannot publish property or other promotions.');
            }
            $ids = array_unique(array_column($posts, 'lokerGianyarListingId'));
            if (array_diff(array_column($posts, 'channelId'), $current->getSelectedChannelIds()) !== []) {
                throw new \RuntimeException('A selected Buffer channel was revoked before submission.');
            }
            if (LokerGianyarListing::query()->postable()->whereKey($ids)->count() !== count($ids)) {
                throw new \RuntimeException('Loker Gianyar listing expired or deleted before Buffer submission.');
            }
            if ($manualLokerTest) {
                $listing = count($ids) === 1 ? LokerGianyarListing::query()->postable()->mediaAvailable()->find(reset($ids)) : null;
                foreach ($posts as $post) {
                    if (! $listing || $listing->contentFingerprint() !== ($post['lokerGianyarFingerprint'] ?? null)) {
                        throw new \RuntimeException('Lowongan berubah atau tidak tersedia; generate ulang preview.');
                    }
                }
            }
        } elseif ($lokerPosts !== [] || $manualLokerTest) {
            throw new \RuntimeException('Loker Gianyar mode is no longer enabled.');
        }
    }

    /**
     * Build the CreatePostInput value object used by both createPost and
     * createPostBatch. Lives in one place so the input shape (channel id,
     * assets, scheduling mode, service-specific metadata) never drifts
     * between the single and batched paths.
     *
     * @param  array{
     *     channelId: string,
     *     text: string,
     *     videoUrl?: ?string,
     *     imageUrl?: ?string,
     *     thumbnailUrl?: ?string,
     *     now?: bool,
     *     channelService?: ?string,
     *     locationTag?: ?string,
     * }  $post
     * @return array<string, mixed>
     */
    private function buildCreatePostInput(array $post): array
    {
        $assets = [];
        if (! empty($post['videoUrl'])) {
            $video = ['url' => $post['videoUrl']];
            if (! empty($post['thumbnailUrl'])) {
                $video['thumbnailUrl'] = $post['thumbnailUrl'];
            }
            $assets[] = ['video' => $video];
        } elseif (! empty($post['imageUrl'])) {
            $assets[] = ['image' => ['url' => $post['imageUrl']]];
        }

        $text = $this->truncateForService(
            (string) ($post['text'] ?? ''),
            $post['channelService'] ?? null,
        );

        $input = [
            'channelId' => $post['channelId'],
            'text' => $text,
            'schedulingType' => 'automatic',
            'mode' => ! empty($post['now']) ? 'shareNow' : 'addToQueue',
            'assets' => $assets,
        ];

        $metadata = $this->buildPostMetadata(
            $post['channelService'] ?? null,
            $text,
            $post['locationTag'] ?? null,
            ! empty($post['imageUrl']) ? 'image' : (! empty($post['videoUrl']) ? 'video' : null),
        );
        if ($metadata !== null) {
            $input['metadata'] = $metadata;
        }

        return $input;
    }

    /**
     * Trim the caption to fit the channel service's hard character limit.
     * Buffer rejects the whole mutation when a single channel's text is too
     * long (e.g. Threads: "posts cannot exceed 500 characters"), and with
     * batched aliased mutations that error fails just that channel — but the
     * better fix is to never send an over-long string in the first place.
     *
     * Limits below match each service's hard cap as of 2026 (not soft "best
     * practice" lengths). Tries to break on a word boundary when reasonably
     * close, and always appends "…" so readers can tell it was truncated.
     */
    private function truncateForService(string $text, ?string $service, ?int $limit = null): string
    {
        if ($service === null || $service === '') {
            return $text;
        }
        $service = mb_strtolower($service);
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        if ($service === 'youtube') {
            $text = str_replace(['<', '>'], ['＜', '＞'], $text);
        }
        // Caps are lower than each platform's stated character limit so emoji
        // weighting (📍 💰 📱 each count as 2 in Buffer's counter) and other
        // edge cases stay under the hard cap. Twitter has the tightest budget
        // so the headroom matters most there.
        $limit ??= match ($service) {
            'twitter', 'x' => 240,    // Twitter's hard limit is 280
            'threads' => 460,         // hard limit 500
            'bluesky' => 260,         // hard limit 300
            'mastodon' => 460,        // hard limit 500
            'pinterest' => 460,       // hard limit 500
            'instagram' => 2196,
            'tiktok' => 2200,
            'facebook', 'youtube' => 5000,
            'linkedin' => 3000,
            'googlebusiness' => 4000,
            default => null,
        };
        if ($limit === null || $this->captionLength($text, $service) <= $limit) {
            return $text;
        }
        // Find a codepoint-safe prefix using the network's counting rules.
        $low = 0;
        $high = mb_strlen($text);
        while ($low < $high) {
            $mid = intdiv($low + $high + 1, 2);
            if ($this->captionLength(mb_substr($text, 0, $mid).'…', $service) <= $limit) {
                $low = $mid;
            } else {
                $high = $mid - 1;
            }
        }
        $cut = $low;
        $truncated = mb_substr($text, 0, $cut);
        // Prefer breaking at the last whitespace if it's not too far back —
        // otherwise we'd lop off most of a long sentence with no spaces.
        $lastSpace = mb_strrpos($truncated, ' ');
        if ($lastSpace !== false && $lastSpace > $cut - 40) {
            $truncated = mb_substr($truncated, 0, $lastSpace);
        }

        return rtrim($truncated).'…';
    }

    private function captionLength(string $text, string $service): int
    {
        if (in_array($service, ['twitter', 'x', 'linkedin'], true)) {
            $minimumUrl = $service === 'linkedin' ? 24 : 23;
            $text = preg_replace_callback('~https?://[^\s]+~iu', fn ($match) => str_repeat('a', max($minimumUrl,
                intdiv(strlen(mb_convert_encoding($match[0], 'UTF-16LE', 'UTF-8')), 2))), $text);
        }
        if (in_array($service, ['twitter', 'x'], true)) {
            // Conservatively count every non-ASCII codepoint as at least two.
            return array_sum(array_map(fn ($char) => strlen($char) === 1 ? 1 : 2, mb_str_split($text)));
        }
        if ($service === 'bluesky' && function_exists('grapheme_strlen')) {
            return grapheme_strlen($text);
        }

        return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2)
            + ($service === 'instagram' ? substr_count($text, "\n") : 0);
    }

    /**
     * Return a `channelId => service` map for the account, reusing the cached
     * channel list when warm and falling back to a fresh listChannels() call
     * otherwise. Callers need this so they can pass `channelService` into
     * createPost — Instagram and Facebook reject the mutation without it.
     *
     * @return array<string, string>
     */
    public function resolveChannelServices(BufferAccount $account): array
    {
        $cacheKey = 'buffer_channels:'.$account->id;
        $channels = Cache::get($cacheKey);
        if ($channels === null) {
            $channels = $this->listChannels($account);
            Cache::put($cacheKey, $channels, 3600);
        }
        $map = [];
        foreach ($channels as $ch) {
            if (! empty($ch['id'])) {
                $map[(string) $ch['id']] = (string) ($ch['service'] ?? '');
            }
        }

        return $map;
    }

    /**
     * Which of these channels already received a post since `$since`, as
     * `channelId => postId`.
     *
     * A Cloudflare 504 is a gateway timeout, so Buffer's origin may have
     * committed the mutation before the proxy gave up. createPostBatch throws
     * in that case, leaving no channel_results and no STATUS_POSTED, so a retry
     * would post the same reel twice. Buffer's createPost takes no idempotency
     * key, so the only way to know is to ask what it actually has.
     *
     * @param  array<int, string>  $channelIds
     * @return array<string, string>
     */
    public function postedChannelsSince(BufferAccount $account, array $channelIds, \DateTimeInterface $since): array
    {
        $channelIds = array_values(array_filter($channelIds));
        if (empty($channelIds)) {
            return [];
        }

        $orgId = $account->organization_id;
        if (! $orgId) {
            $orgId = $this->authenticate($account)['organization_id'];
        }

        $data = $this->graphql($account, '
            query ($orgId: OrganizationId!, $channelIds: [ChannelId!], $start: DateTime!) {
                posts(first: 50, input: {
                    organizationId: $orgId,
                    filter: { channelIds: $channelIds, createdAt: { start: $start } }
                }) {
                    edges { node { id channelId } }
                }
            }
        ', [
            'orgId' => $orgId,
            'channelIds' => $channelIds,
            'start' => $since->format(\DATE_ATOM),
        ]);

        $found = [];
        foreach ($data['posts']['edges'] ?? [] as $edge) {
            $node = $edge['node'] ?? [];
            if (! empty($node['channelId']) && ! empty($node['id'])) {
                $found[(string) $node['channelId']] = (string) $node['id'];
            }
        }

        return $found;
    }

    /**
     * Build the `metadata` field for a createPost mutation based on the
     * channel's service and media. Instagram and Facebook require `type=post`
     * for images and `type=reel` for reels; YouTube requires `title`. Other
     * services accept media without service-specific metadata.
     *
     * @return array<string, array<string, mixed>>|null
     */
    private function buildPostMetadata(
        ?string $channelService,
        string $text,
        ?string $locationTag = null,
        ?string $mediaType = null,
    ): ?array {
        if ($channelService === null || $channelService === '') {
            return null;
        }
        $service = mb_strtolower($channelService);

        if ($service === 'instagram') {
            // Instagram requires both `type` and `shouldShareToFeed`. An
            // image is a regular feed post; generated vertical videos are
            // reels. Both should appear on the user's profile grid.
            $instagram = [
                'type' => $mediaType === 'image' ? 'post' : 'reel',
                'shouldShareToFeed' => true,
            ];
            $tag = trim((string) ($locationTag ?? ''));
            if ($tag !== '') {
                // Buffer's InstagramGeolocationInput accepts either id or text;
                // we send text and let Buffer resolve to a Facebook Places ID.
                $instagram['geolocation'] = ['text' => $tag];
            }

            return ['instagram' => $instagram];
        }

        return match ($service) {
            'facebook' => ['facebook' => ['type' => $mediaType === 'image' ? 'post' : 'reel']],
            'youtube' => ['youtube' => [
                // YouTube's input requires `title` AND `categoryId` on create.
                // Buffer's category IDs are YouTube's standard set; 22
                // (People & Blogs) is the safest neutral fit for property
                // showcase videos. Switch to 19 (Travel & Events) if Bali-
                // tourism framing turns out better for the algorithm.
                'title' => $text !== ''
                    ? $this->truncateForService(strtok($text, "\n") ?: $text, 'youtube', 100)
                    : 'Property reel',
                'categoryId' => '22',
            ]],
            default => null,
        };
    }

    /**
     * Execute a GraphQL query/mutation, returning the `data` block. Throws on
     * HTTP error or any `errors[]` returned by Buffer.
     *
     * @param  array<string, mixed>  $variables
     * @param  int  $timeout  Seconds before giving up.
     *                        Default 30 is fine for most
     *                        single-operation queries;
     *                        batched createPost passes a
     *                        longer value because Buffer
     *                        validates the video URL N times
     *                        in serial for an N-channel batch.
     * @return array<string, mixed>
     */
    protected function graphql(BufferAccount $account, string $query, array $variables = [], int $timeout = 30): array
    {
        $this->lastRequestRetried = false;
        $quota = app(BufferRateLimit::class);
        if (! $this->quotaProbe && $quota->blockedState($account)) {
            throw new BufferQuotaPaused($quota->description($account));
        }
        $requestStartedAt = CarbonImmutable::now();
        $token = $account->access_token;
        if (! is_string($token) || $token === '') {
            throw new \RuntimeException('BufferAccount has no access_token.');
        }

        // Retry transient upstream failures. Buffer sits behind Cloudflare and
        // returns 504s, drops connections, and emits spurious 401s when it is
        // unhealthy; on 2026-08-15 that took out ten posting slots because this
        // was the one outbound client in the codebase without a retry.
        // throw: false so an exhausted retry still lands in assertOk() and
        // produces the same RuntimeException message callers already expect.
        $failures = 0;

        $response = Http::withHeaders([
            'Authorization' => 'Bearer '.$token,
            'Content-Type' => 'application/json',
        ])
            ->timeout($timeout)
            ->retry(
                self::RETRY_BACKOFF_MS,
                0,
                function (\Throwable $e) use (&$failures): bool {
                    $retry = $this->isRetryable($e, ++$failures);
                    $this->lastRequestRetried = $this->lastRequestRetried || $retry;

                    return $retry;
                },
                throw: false,
            )
            ->post($this->endpoint, [
                'query' => $query,
                'variables' => (object) $variables, // force {} not [] when empty
            ]);

        $quota->observeResponse($account, $response, $this->quotaProbe, $requestStartedAt);
        $this->assertOk($response);

        $body = $response->json() ?? [];

        if (! empty($body['errors'])) {
            if (collect($body['errors'])->contains(fn ($e) => data_get($e, 'extensions.code') === 'RATE_LIMIT_EXCEEDED')) {
                throw new \RuntimeException(BufferRateLimit::failureMessage($response));
            }
            $first = $body['errors'][0]['message'] ?? 'unknown GraphQL error';
            Log::warning('BufferService: GraphQL error', [
                'error' => $first,
                'errors' => $body['errors'],
            ]);
            throw new \RuntimeException("Buffer GraphQL error: {$first}");
        }

        return $body['data'] ?? [];
    }

    /**
     * Is this failure worth another attempt?
     *
     * @param  int  $failures  How many attempts have failed so far, this one included.
     */
    private function isRetryable(\Throwable $e, int $failures): bool
    {
        if ($this->quotaProbe || $this->singleAttemptWrite) {
            return false; // One read-only probe, or one non-idempotent submission.
        }
        // Read requests may be retried. Loker mutations have already returned
        // above: a missing answer does not prove that Buffer rejected a write.
        if ($e instanceof ConnectionException) {
            return true;
        }

        if (! $e instanceof RequestException || ! $e->response) {
            return false;
        }

        $status = $e->response->status();

        if ($status === 401) {
            return $failures < self::UNAUTHENTICATED_ATTEMPTS;
        }

        if ($status === 429) {
            // Never spend minute/second-scale retries inside a closed quota
            // window. Persist reset metadata; a later eligible slot can run.
            return false;
        }

        // 4xx other than 401 means we sent something wrong — repeating it
        // just spends the budget on the same rejection.
        return $status >= 500;
    }

    private function assertOk(Response $response): void
    {
        if ($response->successful()) {
            return;
        }
        if ($response->status() === 429) {
            throw new \RuntimeException(BufferRateLimit::failureMessage($response));
        }
        Log::warning('BufferService: HTTP failure', [
            'status' => $response->status(),
            'body' => mb_substr($response->body(), 0, 500),
        ]);
        throw new \RuntimeException(
            'Buffer API HTTP '.$response->status().': '
            .mb_substr($response->body(), 0, 200),
        );
    }
}
