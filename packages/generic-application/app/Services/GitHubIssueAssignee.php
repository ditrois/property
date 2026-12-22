<?php

namespace App\Services;

final class GitHubIssueAssignee
{
    /** Route future work without changing the original user's historical identity. */
    public static function resolve(?string $username): ?string
    {
        return strtolower(trim($username ?? '')) === \App\Support\RuntimePolicy::text('extension.texts.T_e36523ad211a9cbf14131fc6') ? \App\Support\RuntimePolicy::text('extension.texts.T_ee0d440fbd4ee292b501c90a') : $username;
    }
}
