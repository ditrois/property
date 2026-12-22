
import __runtimeData from "../../resources/runtime-data.cjs";
import { itemId } from './fb-marketplace-variants.mjs';

const PRIORITY_RANK = new Map([
  ['High Priority', 0],
  ['Paid Endorse', 1],
  ['Medium Priority', 2],
  ['Low Priority', 3],
]);

export const MAX_UPLOADS_PER_ACCOUNT_PER_DAY = 3;

// Ranking needs lifetime evidence, not just active/approved offers. This is a
// read-only membership index, NOT publication dates or proof of current approval.
// Freshness, exact mapping, per-property capacity and daily caps remain separate.
export function postingHistoryByAccount(ledger, accounts) {
  const history = new Map(accounts.map((a) => [a.account, new Set()]));
  const aliases = new Map();
  for (const account of accounts) {
    for (const name of [account.account, account.facebookName, ...(account.aliases ?? [])].filter(Boolean)) {
      if (aliases.has(name) && aliases.get(name) !== account) throw new Error('Ambiguous posting-history account alias.');
      aliases.set(name, account);
    }
  }
  const record = (account, row) => {
    if ((row.facebook_url && row.facebook_url !== account.facebookUrl)
        || (row.seller_id && account.facebookSellerId && row.seller_id !== account.facebookSellerId)) {
      throw new Error('Posting-history seller/profile identity conflict; reconcile before selection.');
    }
    const propertyId = Number(row.property_id);
    if (Number.isInteger(propertyId) && propertyId > 0) history.get(account.account).add(propertyId);
  };
  for (const profile of ledger.marketplace_inventory?.profiles ?? []) {
    const account = aliases.get(profile.account);
    if (!account) continue; // Retired/unrelated identities never lend another profile history.
    if (profile.facebook_url !== account.facebookUrl
        || (profile.seller_id && account.facebookSellerId && profile.seller_id !== account.facebookSellerId)) {
      throw new Error('Posting-history inventory profile conflict.');
    }
    for (const offer of profile.offers ?? []) {
      if (offer.mapping_verified === true && itemId(offer.marketplace_url)) record(account, offer);
    }
  }
  for (const row of ledger.assignments) {
    const account = aliases.get(row.account);
    if (!account) continue;
    // Review/rejected/deleted or a user waiver never erases an actual submission.
    // A never-submitted cancelled/skipped reservation is not a claimed publication.
    if (itemId(row.marketplace_url ?? row.url) || row.status === 'published'
        || row.published_at || row.submitted_at || row.post_attempted_at) record(account, row);
  }
  return history;
}

export function witaDate(value) {
  const date = value instanceof Date ? value : new Date(value);
  if (Number.isNaN(date.getTime())) return null;
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Makassar', year: 'numeric', month: '2-digit', day: '2-digit',
  }).formatToParts(date);
  const get = (type) => parts.find((part) => part.type === type)?.value;
  return `${get('year')}-${get('month')}-${get('day')}`;
}

export function isNewPropertyForDate(property, date) {
  return Boolean(property?.created_at) && witaDate(property.created_at) === date;
}

// The web ledger lock serializes these reservations across hourly runs/issues.
// This counts recorded uploads, including work assigned on an older date, plus
// today's commitments. It cannot discover unrecorded manual Facebook uploads;
// the generated execution preflight must check those before every submission.
export function dailyAccountCapacity(ledger, account, date) {
  const names = new Set([account.account, ...(account.aliases ?? [])]);
  const occupied = new Set();
  let reason = null;
  const observations = new Map();
  const dayOf = (value) => {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}(?:$|T.+(?:Z|[+-]\d{2}:\d{2})$)/.test(value)) return null;
    const [year, month, dayOfMonth] = value.slice(0, 10).split('-').map(Number);
    if (month < 1 || month > 12 || dayOfMonth < 1 || dayOfMonth > new Date(Date.UTC(year, month, 0)).getUTCDate()) return null;
    const day = witaDate(value);
    return (value.length === 10 && day !== value) || (day && day > date) ? null : day;
  };
  // A verified observation proves an exact item already existed by that day;
  // it is NOT a guessed publication date. Include manual/nonproperty item IDs
  // from the reconciled register, not only generator-created assignments.
  for (const profile of ledger.marketplace_inventory?.profiles ?? []) {
    if (!names.has(profile.account)) continue;
    if (profile.facebook_url !== account.facebookUrl) reason = 'Identitas profil inventaris harian tidak cocok.';
    // A scoped ambiguity or product classification never makes an undated
    // upload disappear from the independent per-day budget.
    for (const url of [...(profile.unmatched_offer_urls ?? []), ...(profile.non_property_offer_urls ?? [])]) {
      const id = itemId(url);
      if (!id) { reason = 'URL observasi harian tidak valid.'; continue; }
      if (!observations.has(id)) observations.set(id, { days: [], actionDays: [] });
    }
    for (const row of [...(profile.offers ?? []), ...(profile.audit_observations ?? []), ...(profile.audit_observation_history ?? [])]) {
      if (row.seller_id && account.facebookSellerId && row.seller_id !== account.facebookSellerId) reason = 'Identitas seller pada observasi harian tidak cocok.';
      const id = itemId(row.marketplace_url);
      if (!id) { reason = 'URL observasi harian tidak valid.'; continue; }
      const known = observations.get(id) ?? { days: [], actionDays: [] };
      for (const value of [row.first_observed_at, row.verified_at].filter(Boolean)) {
        const day = dayOf(value);
        if (!day) reason = 'Waktu observasi tidak valid; jangan menebak tanggal upload.';
        else known.days.push(day);
      }
      for (const value of [row.published_at, row.submitted_at, row.post_attempted_at].filter(Boolean)) {
        const day = dayOf(value);
        if (!day) reason = 'Tanggal publikasi/submit inventaris tidak valid.';
        else known.actionDays.push(day);
      }
      observations.set(id, known);
    }
    // A platform timestamp can prove an item already existed before today even
    // when it was first observed today. Keep that upper bound separate from the
    // actual observation and publication timestamps; it never erases a real
    // upload/attempt recorded today. Only exact, already-known items qualify.
    const proofs = profile.existence_evidence ?? [];
    if (!Array.isArray(proofs)) reason = 'Bukti batas keberadaan inventaris tidak valid.';
    else for (const proof of proofs) {
      const id = itemId(proof?.marketplace_url);
      const byDay = dayOf(proof?.existed_by);
      const readDay = dayOf(proof?.observed_at);
      const known = observations.get(id);
      if (proof?.version !== 'marketplace-existence-evidence-v1' || !id || !known
          || !account.facebookSellerId || proof.seller_id !== account.facebookSellerId
          || !byDay || !readDay || !String(proof.existed_by).includes('T') || !String(proof.observed_at).includes('T')
          || Date.parse(proof.existed_by) > Date.parse(proof.observed_at)
          || Date.parse(proof.observed_at) > Date.now()
          || typeof proof.basis !== 'string' || !proof.basis.trim()
          || !Array.isArray(proof.evidence_urls) || !proof.evidence_urls.length
          || proof.evidence_urls.some((url) => typeof url !== 'string'
            || !/^https:\/\/(?:github\.com\/ditrois\/|docs\.google\.com\/spreadsheets\/d\/)[^\s]+$/.test(url))) {
        reason = 'Bukti batas keberadaan tidak lengkap/konflik; jangan menebak tanggal upload.';
        continue;
      }
      known.days.push(byDay);
    }
  }
  for (const row of ledger.marketplace_sheet_reconciliation?.records ?? []) {
    if (!names.has(row.account)) continue;
    const id = itemId(row.marketplace_url);
    if (!id || (account.facebookSellerId && row.seller_id !== account.facebookSellerId)) {
      reason = 'Identitas observasi spreadsheet tidak cocok.'; continue;
    }
    const known = observations.get(id) ?? { days: [], actionDays: [] };
    const day = dayOf(row.observed_at);
    if (!day) reason = 'Waktu observasi spreadsheet tidak valid.';
    else known.days.push(day);
    observations.set(id, known);
  }
  for (const [index, row] of ledger.assignments.entries()) {
    if (!names.has(row.account)) continue;
    if (row.facebook_url && row.facebook_url !== account.facebookUrl) {
      reason = 'Identitas profil pada history harian tidak cocok; rekonsiliasi sebelum posting.';
    }
    const id = itemId(row.marketplace_url ?? row.url);
    const attempts = [row.published_at, row.submitted_at, row.post_attempted_at].filter(Boolean);
    const days = attempts.map(dayOf);
    const observedEarlier = id && observations.get(id)?.days.some((day) => day < date);
    if (days.some((day) => !day)) reason = 'Tanggal publikasi/submit tidak valid; jangan menebak kuota harian.';
    if ((id || row.status === 'published') && attempts.length === 0 && !observedEarlier) {
      reason = 'Tanggal publikasi history belum diketahui; rekonsiliasi sebelum menambah kuota.';
    }
    const neverSubmitted = !id && attempts.length === 0;
    if (neverSubmitted && ['cancelled', 'skipped', 'unavailable', 'deleted'].includes(row.status)) continue;
    if (row.date === date || days.includes(date)) occupied.add(id ? `item:${id}` : `reservation:${index}`);
    if (id) {
      const known = observations.get(id) ?? { days: [], actionDays: [] };
      known.actionDays.push(...days.filter(Boolean)); observations.set(id, known);
    }
  }
  for (const [id, known] of observations) {
    if (known.actionDays.includes(date)) occupied.add(`item:${id}`);
    else if (known.actionDays.length === 0 && !known.days.some((day) => day < date)) {
      // If first seen today, reserve conservatively; do not claim uploaded today.
      if (known.days.length) occupied.add(`item:${id}`);
      else reason = 'Tanggal upload dan bukti keberadaan sebelum hari ini belum diketahui.';
    }
  }
  return {
    occupied: occupied.size,
    remaining: reason ? 0 : Math.max(0, MAX_UPLOADS_PER_ACCOUNT_PER_DAY - occupied.size),
    maximum: MAX_UPLOADS_PER_ACCOUNT_PER_DAY,
    reason,
  };
}

function priorityRank(property) {
  return PRIORITY_RANK.get(property.priority) ?? 99;
}

export function newPropertiesForDate(properties, date) {
  return properties.filter((property) => isNewPropertyForDate(property, date)).sort((a, b) => (
    priorityRank(a) - priorityRank(b) || new Date(b.created_at) - new Date(a.created_at)
  ));
}

export function seededRandom(seed) {
  let state = __runtimeData.value("extension.javascript.JS_6a588696ca26facaa83703a2");
  for (const character of String(seed)) {
    state ^= character.codePointAt(0);
    state = Math.imul(state, __runtimeData.value("extension.javascript.JS_87b030223957be9fa8be86cc"));
  }
  return () => {
    state += __runtimeData.value("extension.javascript.JS_c449880413d3eabdc5266fd2");
    let value = state;
    value = Math.imul(value ^ (value >>> 15), value | 1);
    value ^= value + Math.imul(value ^ (value >>> 7), value | 61);
    return ((value ^ (value >>> 14)) >>> 0) / __runtimeData.value("extension.javascript.JS_6c1ca4002509bc24e93aa421");
  };
}

function shuffled(items, random) {
  const result = [...items];
  for (let index = result.length - 1; index > 0; index -= 1) {
    const swapIndex = Math.floor(random() * (index + 1));
    [result[index], result[swapIndex]] = [result[swapIndex], result[index]];
  }
  return result;
}

export function planAccountSelection({
  properties,
  newProperties,
  existingPropertyIds,
  accountHistory,
  reservedFallbackIds,
  maximumCount = MAX_UPLOADS_PER_ACCOUNT_PER_DAY,
  committedCount = existingPropertyIds.size,
  random = Math.random,
}) {
  if (!Number.isInteger(maximumCount) || maximumCount < 0
      || !Number.isInteger(committedCount) || committedCount < 0) {
    throw new Error('Daily capacity must use nonnegative integer counts.');
  }
  const maximum = Math.min(maximumCount, MAX_UPLOADS_PER_ACCOUNT_PER_DAY);
  const slots = Math.max(0, maximum - committedCount);
  const existingIds = new Set([...existingPropertyIds].map(Number));
  const newIds = new Set(newProperties.map((property) => Number(property.id)));
  const candidates = newProperties.filter((property, index, all) => !existingIds.has(Number(property.id))
    && all.findIndex((candidate) => Number(candidate.id) === Number(property.id)) === index);
  const requiredNew = candidates.filter((property) => !accountHistory.has(Number(property.id))).slice(0, slots);
  const selectedNewIds = new Set(requiredNew.map((property) => Number(property.id)));
  // A newly-created source record that already has a submission on this profile
  // must not leapfrog older genuinely never-posted stock or force another variant.
  const deferredNewProperties = candidates.filter((property) => !selectedNewIds.has(Number(property.id)));
  const remaining = Math.max(0, slots - requiredNew.length);
  const unavailable = new Set([
    ...[...reservedFallbackIds].map(Number),
    ...existingIds,
    ...newIds,
  ]);
  const available = properties.filter((property, index, all) => !unavailable.has(Number(property.id))
    && all.findIndex((candidate) => Number(candidate.id) === Number(property.id)) === index);
  const neverPosted = shuffled(
    available.filter((property) => !accountHistory.has(Number(property.id))),
    random,
  );
  const reposts = shuffled(
    available.filter((property) => accountHistory.has(Number(property.id))),
    random,
  );

  return {
    newProperties: requiredNew,
    fallbackProperties: [...neverPosted, ...reposts].slice(0, remaining),
    maximumCount: maximum,
    deferredNewProperties,
  };
}
