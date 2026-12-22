<?php

return [
    // Two-stage rollout: deploy compatible readers first, then enable bounded writes.
    'chunk_storage_writes' => env('RECURRING_STATE_CHUNK_WRITES', false),
    // Deployment is inert until Actions have relinquished ownership and a
    // cutover timestamp has been recorded. Never reuse a build-time token.
    'enabled' => env('RECURRING_ISSUES_ENABLED', false),
    'completion_reports_enabled' => env('ISSUE_COMPLETION_REPORTS_ENABLED', true),
    'starts_at' => env('RECURRING_ISSUES_STARTS_AT'),
    'github_token' => env('RECURRING_ISSUES_GITHUB_TOKEN'),
    // Enable only after all Property writers and the private tracker are ready.
    'property_tracker_identity_enabled' => env('RECURRING_ISSUES_PROPERTY_TRACKER_IDENTITY_ENABLED', false),
    'retry_minutes' => 5,
    'node_binary' => env('RECURRING_ISSUES_NODE_BINARY', 'node'),
    'property_api_base' => env('RECURRING_ISSUES_PROPERTY_API_BASE', \App\Support\RuntimeData::text('extension.texts.T_d345ba8179217399b71dd74a')),
    'pat_expiry' => env('RECURRING_ISSUES_PAT_EXPIRY'),
    'drift_token' => env('RECURRING_ISSUES_DRIFT_TOKEN'),
    // Independent inventory: a restricted PAT's repository list is not proof
    // that every organization repository was visible to the audit.
    'drift_expected_repositories' => [\App\Support\RuntimeData::text('extension.texts.T_82ef114f1b001b3e7706d20b'), \App\Support\RuntimeData::text('extension.texts.T_c58e92487f5c1ea28d9b2975'), \App\Support\RuntimeData::text('extension.texts.T_74c20e59c44df7814eaabfdd'), \App\Support\RuntimeData::text('extension.texts.T_6d241a72ebedc74fca2072d1'), \App\Support\RuntimeData::text('extension.texts.T_d68097d8826aaddf117c95e2'), \App\Support\RuntimeData::text('extension.texts.T_23be3a8d8cd83705cd4760d2'), \App\Support\RuntimeData::text('extension.texts.T_0c3253d6ce8b3c686314b009'), \App\Support\RuntimeData::text('extension.texts.T_cfe28784cb338da05d1e6f7b'), \App\Support\RuntimeData::text('extension.texts.T_345c5038d0fda1a9962a5364'), \App\Support\RuntimeData::text('extension.texts.T_103035b07a40fa3aaedc7801'), \App\Support\RuntimeData::text('extension.texts.T_aad956a903f44155c09968b3'), \App\Support\RuntimeData::text('extension.texts.T_5892d36ff7702cdf0621157c'), \App\Support\RuntimeData::text('extension.texts.T_5d3d8ac25927685802b610b5'), \App\Support\RuntimeData::text('extension.texts.T_503d0771ce1331fb94c365a4'), \App\Support\RuntimeData::text('extension.texts.T_04bbea1dc2fea7f83cf289b9'), \App\Support\RuntimeData::text('extension.texts.T_970b0cbf50156a655700d1d1'), \App\Support\RuntimeData::text('extension.texts.T_8a6bb2b4ba8e2960cb559c48'), \App\Support\RuntimeData::text('extension.texts.T_57ca5f94ab30f40154968f05')],
    'drift_private_repository_rename' => ['repository_id' => 1485844407, 'before' => \App\Support\RuntimeData::text('extension.texts.T_603d851fd452a65b94479d9c'), 'after' => \App\Support\RuntimeData::text('extension.texts.T_23be3a8d8cd83705cd4760d2')],
];
