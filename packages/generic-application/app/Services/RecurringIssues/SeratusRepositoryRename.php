<?php

namespace App\Services\RecurringIssues;

/** Historical URL compatibility only: never use the reused public name as an API target. */
final class SeratusRepositoryRename
{
    public const PRIVATE_REPOSITORY = 'ditrois/seratus-art-private';
    public static function issueUrl(string $repository, string $url): string
    {
        if ($repository === self::PRIVATE_REPOSITORY && preg_match(\App\Support\RuntimePolicy::text('extension.texts.T_9d28cefc61244245c8395378'), $url)) {
            return str_replace(\App\Support\RuntimePolicy::text('extension.texts.T_7234a6bc708cb88241800947'), 'https://github.com/' . self::PRIVATE_REPOSITORY . '/', $url);
        }
        return $url;
    }
}
