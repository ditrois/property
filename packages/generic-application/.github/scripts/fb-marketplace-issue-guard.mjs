export const DAILY_MARKETPLACE_TITLE_PREFIX = 'Posting properti reguler FB Marketplace';
const LEGACY_PREFIX = 'Tambah at least 5 postingan baru di FB marketplace per hari';

export function isDailyMarketplaceIssue(issue) {
  return !issue.pull_request && [DAILY_MARKETPLACE_TITLE_PREFIX, LEGACY_PREFIX].some((prefix) => issue.title?.startsWith(prefix));
}

export function findPreviousOpenMarketplaceIssue(issues, currentTitle) {
  return issues.find((issue) => isDailyMarketplaceIssue(issue)
    && issue.state === 'open'
    && issue.title !== currentTitle);
}
