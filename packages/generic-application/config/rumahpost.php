<?php

return [

    /*
    |--------------------------------------------------------------------------
    | RumahPost base URL
    |--------------------------------------------------------------------------
    | Every endpoint (authorize, token, sync, disconnect) hangs off this host.
    | Overridable so tests and staging can point somewhere else.
    */
    'base_url' => rtrim((string) env('RUMAHPOST_BASE_URL', 'https://rumahpost.com'), '/'),

    /*
    |--------------------------------------------------------------------------
    | OAuth client credentials issued to property by RumahPost
    |--------------------------------------------------------------------------
    | Env names deliberately match the RumahPost side, so one credential pair
    | is described the same way in both repos.
    |
    | While client_id or client_secret is unset the whole integration is off:
    | the connect button is disabled and every sync job returns without a
    | request. That is what lets this ship before the credentials exist.
    */
    'client_id' => env('PROPERTY_CLIENT_ID'),
    'client_secret' => env('PROPERTY_CLIENT_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | OAuth redirect URI
    |--------------------------------------------------------------------------
    | RumahPost compares this byte-for-byte between the authorize redirect and
    | the token exchange, so both use this single value. Falls back to the
    | named route, which is right whenever APP_URL is right.
    */
    'redirect_uri' => env('PROPERTY_REDIRECT_URI'),

    /*
    |--------------------------------------------------------------------------
    | Category slug → RumahPost property type
    |--------------------------------------------------------------------------
    | RumahPost accepts RUMAH, APARTEMEN, TANAH and RUKO. This repo only seeds
    | the roots `tanah` and `rumah-bangunan`, so APARTEMEN and RUKO are
    | unreachable today — this map is how they become reachable when such a
    | category is added, without a code change.
    |
    | Lookup tries the property's own category slug first, then its root's.
    | An unmapped category rejects the property locally with
    | UNSUPPORTED_PROPERTY_TYPE rather than guessing: RumahPost validates this
    | field as a strict enum, and one bad value fails the entire batch.
    */
    'property_types' => [
        'tanah' => 'TANAH',
        'rumah-bangunan' => 'RUMAH',
    ],

    /*
    |--------------------------------------------------------------------------
    | Properties per sync request
    |--------------------------------------------------------------------------
    | RumahPost rejects a batch larger than 500. A full sync sends the highest
    | ranked Published properties up to this limit; anything below the cut is
    | outside any plan quota anyway, and the count dropped is reported.
    */
    'full_sync_limit' => 500,

    /*
    |--------------------------------------------------------------------------
    | HTTP timeouts (seconds)
    |--------------------------------------------------------------------------
    | `sync_timeout` must be at least RumahPost's own route budget, which is
    | `maxDuration = 300` on their sync handler. Giving up earlier than they can
    | answer is worse than waiting:
    |
    |   - a sync that actually succeeded looks like a failure here, and
    |   - their idempotency record is written only after the batch has been
    |     applied, so a retry that arrives while the first apply is still in
    |     flight finds no record and starts a second concurrent apply. Waiting
    |     for their answer is what keeps the retry a genuine replay.
    |
    | SyncPropertiesToRumahpost::$timeout must in turn exceed this, so the HTTP
    | layer decides the outcome rather than the queue worker killing the job
    | mid-request. The queue's own `retry_after` (660s, see config/queue.php)
    | already exceeds both.
    */
    'token_timeout' => 15,
    'sync_timeout' => 300,

];
