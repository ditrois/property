export const DAILY_LELANG_MARKETPLACE_TITLE_PREFIX = 'Tambah postingan lot lelang baru di FB marketplace per hari';
const INDONESIAN_MONTHS = new Map([
  ['Januari', '01'], ['Februari', '02'], ['Maret', '03'], ['April', '04'],
  ['Mei', '05'], ['Juni', '06'], ['Juli', '07'], ['Agustus', '08'],
  ['September', '09'], ['Oktober', '10'], ['November', '11'], ['Desember', '12'],
]);

/**
 * The previous still-open lelang Marketplace task, if there is one.
 *
 * A second open task splits the operator's attention and both end up half done,
 * so a new date is not opened until the last one is closed. Deliberately matches
 * only the lelang prefix: the property Marketplace task runs on its own schedule
 * and the two do not block each other.
 */
export function findPreviousOpenLelangMarketplaceIssue(issues, currentTitle) {
  return issues.find((issue) => !issue.pull_request
    && issue.state === 'open'
    && issue.title?.startsWith(DAILY_LELANG_MARKETPLACE_TITLE_PREFIX)
    && issue.title !== currentTitle);
}

/** Read the WITA task date from the generated Indonesian issue title. */
export function lelangMarketplaceIssueDate(title) {
  const match = String(title ?? '').match(/,\s+[^,]+,\s+(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})\s+—/);
  const month = match && INDONESIAN_MONTHS.get(match[2]);
  if (!match || !month) return undefined;
  return `${match[3]}-${month}-${match[1].padStart(2, '0')}`;
}

/**
 * Parse exactly the lot reservations rendered in an issue, grouped by account.
 * This is used only to reconcile the issue against live eligibility; unknown
 * account headings are ignored so malformed issue text cannot release ledger
 * entries belonging to another account.
 */
export function lelangMarketplaceIssueReservations(issue, accounts) {
  const reservations = new Map(accounts.map(({ account }) => [account, new Set()]));
  let currentAccount;

  for (const line of String(issue?.body ?? '').split(/\r?\n/)) {
    const heading = line.match(/^## Akun FB Marketplace: \*\*(.+)\*\*$/);
    if (heading) {
      currentAccount = reservations.has(heading[1]) ? heading[1] : undefined;
      continue;
    }
    const lot = line.match(/^- \[[ xX]\] Sumber operasional: \[Lot #(\d+)\]/);
    if (currentAccount && lot) reservations.get(currentAccount).add(Number(lot[1]));
  }

  return reservations;
}

/**
 * Match a generated issue's visible reservations to ledger rows. New rows use
 * issue_number; legacy rows are matched by the generated WITA date in title.
 * A partial match is invalid because automatic refresh must never silently
 * discard a reservation whose audit record is missing.
 */
export function lelangMarketplaceIssueAssignments(issue, assignments, accounts) {
  const reservations = lelangMarketplaceIssueReservations(issue, accounts);
  const issueDate = lelangMarketplaceIssueDate(issue?.title);
  const expected = [...reservations.values()].reduce((total, ids) => total + ids.size, 0);
  const issueAssignments = assignments.filter((assignment) => {
    if (assignment.issue_number != null) return Number(assignment.issue_number) === Number(issue.number);
    // Legacy rows lack an issue number. Only consider accounts represented by
    // at least one visible reservation, so another task/account on the same
    // date cannot be mistaken for this issue.
    return Boolean(issueDate
      && assignment.date === issueDate
      && (reservations.get(assignment.account)?.size ?? 0) > 0);
  });
  const expectedKeys = new Set([...reservations].flatMap(([account, ids]) =>
    [...ids].map((id) => `${account}\u0000${id}`)
  ));
  const issueKeys = issueAssignments.map(({ account, auction_id }) => `${account}\u0000${Number(auction_id)}`);
  const issueKeySet = new Set(issueKeys);
  const exactMatch = issueAssignments.every((assignment) =>
    reservations.get(assignment.account)?.has(Number(assignment.auction_id))
  );
  const complete = expected > 0
    && issueAssignments.length === expected
    && issueKeySet.size === expected
    && exactMatch
    && [...expectedKeys].every((key) => issueKeySet.has(key));

  return { reservations, assignments: issueAssignments, complete };
}
