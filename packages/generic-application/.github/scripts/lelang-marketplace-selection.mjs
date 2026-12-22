
import __runtimeData from "../../resources/runtime-data.cjs";
/**
 * Which auction lots each Marketplace account posts on a given date.
 *
 * Differs from the property planner in two ways, both because a lot expires.
 *
 * Selection consumes the API's Buffer order rather than random: Gianyar,
 * Denpasar, Badung, then other locations, with the soonest bidding deadline
 * first inside each bucket. Random choice would violate the shared rotation.
 *
 * Because every account then wants the same few lots, the account order rotates
 * with the date, so the same account does not take the most urgent lot every day.
 */

export const MINIMUM_LOTS_PER_ACCOUNT = 5;
export const REPOST_COOLDOWN_DAYS = 7;

/**
 * Release only today's unpublished reservations that disappeared from the live
 * API. Published history and other dates are immutable audit records.
 */
export function releaseIneligibleAssignments(assignments, date, eligibleIds) {
  const eligible = new Set([...eligibleIds].map(Number));
  const released = [];
  const kept = assignments.filter((assignment) => {
    if (assignment.date !== date || assignment.status !== 'assigned') return true;
    if (eligible.has(Number(assignment.auction_id))) return true;
    released.push(assignment);
    return false;
  });

  return { assignments: kept, released };
}

/** Release only stale, unpublished reservations that belong to this issue. */
export function releaseIneligibleIssueAssignments(assignments, issueAssignments, eligibleIds) {
  const eligible = new Set([...eligibleIds].map(Number));
  // Use the exact rows returned by the issue/ledger guard, not account+lot
  // alone: another date or issue may legitimately reserve the same lot.
  const reservations = new Set(issueAssignments);
  const released = [];
  const kept = assignments.filter((assignment) => {
    const reserved = reservations.has(assignment);
    if (assignment.status !== 'assigned' || !reserved || eligible.has(Number(assignment.auction_id))) return true;
    released.push(assignment);
    return false;
  });

  return { assignments: kept, released };
}

/**
 * Rotate the account order by date, so first pick moves around.
 *
 * Deterministic on purpose: re-running the same day must reproduce the same plan,
 * or a re-run would reshuffle reservations the operator is already working from.
 */
export function rotateAccounts(accounts, date) {
  if (accounts.length === 0) return [];
  const days = Math.floor(Date.parse(`${date}T00:00:00Z`) / __runtimeData.value("extension.javascript.JS_619d6a33617fad349ba0aa57"));
  if (!Number.isFinite(days)) return [...accounts];
  const offset = ((days % accounts.length) + accounts.length) % accounts.length;
  return [...accounts.slice(offset), ...accounts.slice(0, offset)];
}

/**
 * @param {object} input
 * @param {Array<{id: number}>} input.lots eligible lots in Buffer priority order
 * @param {Array<{account: string}>} input.accounts
 * @param {string} input.date WITA date the plan is for, used for the rotation
 * @param {Map<string, Set<number>>} input.existingByAccount lot ids already reserved today
 * @param {Map<string, Set<number>>} input.historyByAccount lot ids this account posted before
 * @param {Map<string, Set<number>>} input.recentlyPostedByAccount lot ids posted inside the cooldown
 * @param {number} input.minimumCount
 * @returns {Map<string, Array<{id: number}>>} newly selected lots per account
 */
export function planLelangSelection({
  lots,
  accounts,
  date,
  existingByAccount = new Map(),
  historyByAccount = new Map(),
  recentlyPostedByAccount = new Map(),
  minimumCount = MINIMUM_LOTS_PER_ACCOUNT,
}) {
  // One lot is never listed twice on the same date, whichever account holds it:
  // four identical listings appearing at once reads as spam to Facebook and to
  // anyone following more than one of the pages.
  const takenToday = new Set();
  for (const ids of existingByAccount.values()) {
    for (const id of ids) takenToday.add(Number(id));
  }

  const selections = new Map(accounts.map(({ account }) => [account, []]));

  for (const { account } of rotateAccounts(accounts, date)) {
    const existing = existingByAccount.get(account) ?? new Set();
    const history = historyByAccount.get(account) ?? new Set();
    const recent = recentlyPostedByAccount.get(account) ?? new Set();
    const wanted = Math.max(0, minimumCount - existing.size);
    if (wanted === 0) continue;

    const available = lots.filter((lot) => !takenToday.has(Number(lot.id)));

    // Match AuctionSelector's two phases exactly: finish every never-posted lot
    // before any repost, then allow only reposts outside the seven-day cooldown.
    // Both groups preserve the API's Buffer priority order.
    const chosen = [
      ...available.filter((lot) => !history.has(Number(lot.id))),
      ...available.filter((lot) => history.has(Number(lot.id)) && !recent.has(Number(lot.id))),
    ].slice(0, wanted);

    for (const lot of chosen) takenToday.add(Number(lot.id));
    selections.set(account, chosen);
  }

  return selections;
}
