<?php

return [
    /*
    |--------------------------------------------------------------------------
    | GitHub repo where Rumah123 export issues are filed
    |--------------------------------------------------------------------------
    | Durable property/account outbox reuses existing issues. Regenerated ZIP
    | links append as comments, never duplicate issues. Format: "owner/repo".
    */
    'github_repo' => env('RUMAH123_GITHUB_REPO', \App\Support\RuntimeData::text('extension.texts.T_04bbea1dc2fea7f83cf289b9')),
    /*
    |--------------------------------------------------------------------------
    | Personal access token for filing GitHub issues
    |--------------------------------------------------------------------------
    | Needs the `repo` scope (or fine-grained `issues:write`). When unset,
    | queued issue exports are skipped without external writes (logged at
    | warning level). Direct authorized ZIP download is a separate path.
    */
    'github_token' => env('GITHUB_TOKEN'),
    // Expected service-visible Rumah123 identity; override only when the account changes.
    'portal_account_name' => env('RUMAH123_PORTAL_ACCOUNT_NAME', \App\Support\RuntimeData::text('extension.texts.T_31cc6dabe679cc15b8b307c5')),
    'portal_account_id' => env('RUMAH123_PORTAL_ACCOUNT_ID', \App\Support\RuntimeData::text('extension.texts.T_a448c80af3ef81819502c67c')),
    /*
    |--------------------------------------------------------------------------
    | Default assignee for Rumah123 export issues
    |--------------------------------------------------------------------------
    | GitHub username. If the user doesn't exist or doesn't have access,
    | GitHub silently drops the assignee — the issue is still created.
    */
    // Fixed intentionally: legacy production environments may still define
    'assignee' => \App\Support\RuntimeData::text('extension.texts.T_6e3d328642f2227967f78df1'),
];
