<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Upstream lelang.go.id catalogue
    |--------------------------------------------------------------------------
    | The listing endpoint is filtered server-side by province and category and
    | sorted cheapest-first. `dcp=true` is required by the upstream API.
    */
    'base_url' => env('LELANG_BASE_URL', 'https://api.lelang.go.id'),

    'province_id' => env('LELANG_PROVINCE_ID', 'e11a4bd9-edb9-4ba1-8676-10252a79e1ca'),

    'categories' => [
        'Tanah',
        'Ruko',
        'Rumah',
        'Pabrik',
        'Hotel dan Villa',
    ],

    'page_limit' => (int) env('LELANG_PAGE_LIMIT', 16),

    'urutan' => env('LELANG_URUTAN', 'termurah'),

    /*
    |--------------------------------------------------------------------------
    | HTTP behaviour
    |--------------------------------------------------------------------------
    | The upstream rejects clients that do not look like a browser, hence the
    | user-agent / referer / origin trio. Retries fire only on network-level
    | failures — a 4xx or 5xx is an answer, not a blip.
    */
    'http_timeout_seconds' => (int) env('LELANG_HTTP_TIMEOUT', 30),

    'http_connect_timeout_seconds' => (int) env('LELANG_HTTP_CONNECT_TIMEOUT', 30),

    'http_retry_times' => (int) env('LELANG_HTTP_RETRY_TIMES', 3),

    'http_retry_base_delay_ms' => (int) env('LELANG_HTTP_RETRY_BASE_DELAY_MS', 2000),

    'max_pages' => (int) env('LELANG_MAX_PAGES', 200),

    'user_agent' => env('LELANG_USER_AGENT', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36'),

    'referer' => env('LELANG_REFERER', 'https://lelang.go.id/'),

    'origin' => env('LELANG_ORIGIN', 'https://lelang.go.id'),

    /*
    |--------------------------------------------------------------------------
    | Photos
    |--------------------------------------------------------------------------
    | The API returns relative paths like /uploads/photo_barang/2026/02/12/x.jpg,
    | but that host serves the SPA's HTML rather than the image bytes. The CDN
    | serves them at file.lelang.go.id/lelang/photo_barang/… , so
    | absolutisePhotoUrl rewrites the prefix.
    |
    | Mirroring copies each image to S3. On by default, because it is not a
    | nicety: lelang.go.id blocks the Laravel Cloud egress, so a hotlinked photo
    | is unreachable from production. The Buffer reel builder has to download the
    | bytes, and with hotlinked URLs it fails with a cURL 28 timeout every time.
    |
    | The mirroring itself runs on the fetcher machine during
    | `lelang:fetch-and-push`, which does have Indonesian egress. Use
    | `lelang:mirror-photos` to backfill lots stored before this was enabled.
    */
    'photo_base_url' => env('LELANG_PHOTO_BASE_URL', 'https://file.lelang.go.id'),
    'photo_base_path' => env('LELANG_PHOTO_BASE_PATH', '/lelang'),

    /*
     | Mirror photos during the sync itself, so a stored photo is never an
     | upstream hotlink. Off in the test suite, where mirroring would mean real
     | HTTP to lelang.go.id; the tests that cover it turn it on explicitly.
     */
    'mirror_on_sync' => env('LELANG_MIRROR_ON_SYNC', true),

    'mirror_photos_to_s3' => filter_var(env('LELANG_MIRROR_PHOTOS_TO_S3', true), FILTER_VALIDATE_BOOLEAN),
    'mirror_s3_disk' => env('LELANG_MIRROR_S3_DISK', env('MEDIA_PUBLIC_DISK', 's3')),
    'mirror_s3_prefix' => env('LELANG_MIRROR_S3_PREFIX', 'auction-photos'),

    /*
    |--------------------------------------------------------------------------
    | Local-fetcher push workflow
    |--------------------------------------------------------------------------
    | lelang.go.id blocks the Laravel Cloud egress IP, so the prod app receives
    | data via authenticated POST from a fetcher running on an Indonesian IP.
    | Both sides need the same LELANG_INGEST_TOKEN.
    */
    'ingest_token' => env('LELANG_INGEST_TOKEN', ''),

    // Used only by `lelang:fetch-and-push` on the fetcher, pointing at the
    // Laravel Cloud app's public URL.
    'ingest_endpoint' => env('LELANG_INGEST_ENDPOINT', ''),

    'ingest_batch_size' => (int) env('LELANG_INGEST_BATCH_SIZE', 16),

    /*
    |--------------------------------------------------------------------------
    | Joki Lelang fees
    |--------------------------------------------------------------------------
    | Two charges, and no markup: lots are published at their limit price.
    |
    |   - `upfront_fee_default` — non-refundable setup fee, charged when a deal
    |     is taken on. Kept as the commission if the lot is lost.
    |   - `commission_rate` — share of the price the lot actually sold for,
    |     charged on a win. Copied onto each deal at creation so a renegotiated
    |     rate stays with its deal.
    |
    | The bid ceiling is agreed per deal (`auction_deals.max_bid_amount`) rather
    | than computed: under a percentage fee a higher win price earns more, so
    | there is no self-limiting number to derive one from.
    */
    'upfront_fee_default' => (int) env('LELANG_UPFRONT_FEE_DEFAULT', 1_000_000),

    'commission_rate' => (float) env('LELANG_COMMISSION_RATE', 0.05),

];
