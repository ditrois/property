<?php

return [
    // Independent from recurring issue creation and completion-report policy.
    // Deploying this code does not activate a second writer.
    'enabled' => env('ISSUE_OPERATIONS_ENABLED', false),
    'starts_at' => env('ISSUE_OPERATIONS_STARTS_AT'),
    'github_token' => env('ISSUE_OPERATIONS_GITHUB_TOKEN', env('RECURRING_ISSUES_GITHUB_TOKEN')),
    'deepseek_key' => env('DEEPSEEK_API_KEY'),
    'node_binary' => env('RECURRING_ISSUES_NODE_BINARY', 'node'),
];
