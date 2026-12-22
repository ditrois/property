
import __runtimeData from "../../resources/runtime-data.cjs";
// Offline, operator-reviewed reconciliation. No Google/Facebook API, credentials,
// database write or freshness promotion. Save only through the web version/lock guard.
import { createHash } from 'node:crypto';
import { itemId } from './fb-marketplace-variants.mjs';

export const SHEET_ID = '1wNXuTI8kLYtqnsXNN9hhJdKefFhxIYBwJLLYv1fT6M8';
export const SHEET_TAB_ID = __runtimeData.value("extension.javascript.JS_df1ad725954c30a091c73a8c");
export const RECONCILIATION_VERSION = 'marketplace-sheet-reconciliation-v1';
export const digest = (value) => createHash('sha256').update(JSON.stringify(value)).digest('hex');

export function sheetObservationTime(value) {
  if (typeof value === 'string' && /^\d{4}-\d\d-\d\d \d\d:\d\d(?::\d\d)? WITA$/.test(value)) {
    value = value.replace(' ', 'T').replace(' WITA', '+08:00');
  }
  // Sheet numeric dates are wall time in its verified Asia/Makassar timezone.
  if ((typeof value === 'number' || /^\d+(?:\.\d+)?$/.test(String(value))) && Number(value) > 30000 && Number(value) < 100000) {
    return new Date(Math.round((Number(value) - 25569) * __runtimeData.value("extension.javascript.JS_619d6a33617fad349ba0aa57")) - 8 * __runtimeData.value("extension.javascript.JS_c48664a448d8a63d99349ce3")).toISOString();
  }
  if (typeof value === 'string' && /^\d{4}-\d\d-\d\dT.+(?:Z|[+-]\d\d:\d\d)$/.test(value) && Number.isFinite(Date.parse(value))) {
    const [year, month, day] = value.slice(0, 10).split('-').map(Number);
    if (month >= 1 && month <= 12 && day >= 1 && day <= new Date(Date.UTC(year, month, 0)).getUTCDate()) return new Date(value).toISOString();
  }
  throw new Error('Original timezone-bearing or numeric Sheet observation time required; do not stamp now.');
}

export function sheetStatus(value) {
  const s = String(value).toLowerCase();
  if (/dalam peninjauan|under.review/.test(s)) return 'under_review';
  if (/removed|dihapus fb|rejected|duplicate/.test(s)) return 'rejected'; // NOT agent-deleted.
  if (/^deleted.*verified/.test(s)) return 'deleted';
  if (/^sold$/.test(s)) return 'sold';
  if (/habis|out.of.stock|oos/.test(s)) return 'out_of_stock';
  if (/^aktif|^active/.test(s)) return 'active';
  if (/owner-readable.*jasa/.test(s)) return 'unknown';
  throw new Error(`Unrecognized Sheet status: ${value}`);
}

function sourceKeys(source) {
  const keys = [source.url];
  if (source.slug) keys.push(`${__runtimeData.text("extension.javascript.JS_fa23fb3108beb851a32afc40")}${source.slug}`, `${__runtimeData.text("extension.javascript.JS_62b4089fd813d7f5774606f9")}${source.slug}`);
  return keys.filter(Boolean);
}

function sourceKey(value) {
  try {
    const u = new URL(value);
    return u.origin === __runtimeData.text("extension.javascript.JS_7cc83464d7573c80f717be81") && /^\/(?:dashboard\/)?properties\//.test(u.pathname)
      ? `${u.origin}${u.pathname.replace(/\/$/, '')}` : null;
  } catch { return null; }
}

export function reconcileSheet({ ledger, rows, accounts, sources, readAt, reviewedMappings = [], reviewedNonProperty = [], spreadsheetId = SHEET_ID, sheetId = SHEET_TAB_ID }) {
  if (spreadsheetId !== SHEET_ID || sheetId !== SHEET_TAB_ID || !Array.isArray(rows) || !Array.isArray(ledger.assignments)) throw new Error('Wrong source sheet or missing ledger/history.');
  if (!Number.isFinite(Date.parse(readAt))) throw new Error('Missing Sheet read timestamp.');
  const enabled = accounts.filter((a) => a.dailyMarketplaceEnabled !== false);
  const names = new Map();
  for (const a of enabled) for (const name of [a.account, a.facebookName, ...(a.aliases ?? [])]) {
    if (names.has(name) && names.get(name) !== a) throw new Error('Ambiguous configured profile alias.');
    names.set(name, a);
  }
  const sourceByUrl = new Map();
  const sourceById = new Map(sources.map((s) => [Number(s.id), s]));
  const reviewed = new Map();
  for (const mapping of reviewedMappings) {
    if (!mapping?.key || reviewed.has(mapping.key) || mapping.mapping_verified !== true
        || !mapping.row_sha256 || !mapping.evidence_url || !mapping.basis) throw new Error('Explicit reviewed exact-item mapping evidence required.');
    reviewed.set(mapping.key, mapping);
  }
  const nonProperty = new Map();
  for (const row of reviewedNonProperty) {
    if (!row?.key || nonProperty.has(row.key) || reviewed.has(row.key)
        || row.classification !== 'non_property' || !row.row_sha256 || !row.basis || !row.evidence_url) {
      throw new Error('Explicit non-property classification evidence required.');
    }
    nonProperty.set(row.key, row);
  }
  for (const s of sources) for (const url of sourceKeys(s)) {
    const key = sourceKey(url); const old = sourceByUrl.get(key);
    if (key && old && Number(old.id) !== Number(s.id)) throw new Error('Conflicting canonical source URL.');
    if (key) sourceByUrl.set(key, s);
  }
  const result = structuredClone(ledger);
  const originalProfiles = result.marketplace_inventory?.profiles ?? [];
  const profiles = new Map(originalProfiles.map((p) => [p.account, p]));
  if (profiles.size !== originalProfiles.length) throw new Error('Duplicate existing profile; no history may be collapsed.');
  const records = []; const seen = new Map(); const report = [];
  for (const row of rows) {
    const v = row.values; const account = names.get(v[0]); const id = itemId(v[1]);
    if (!account || !id || !Number.isInteger(row.row) || row.row < 6) throw new Error('Invalid seller/item/Sheet-row identity.');
    const key = `${account.facebookSellerId}:${id}`;
    if (seen.has(id)) throw new Error(`Duplicate/cross-profile item ${id}; reconcile aliases/conflicts first.`);
    seen.set(id, key);
    const verifiedAt = sheetObservationTime(v[3]);
    if (Date.parse(verifiedAt) > Date.parse(readAt)) throw new Error('Observation cannot be newer than the Sheet read.');
    const status = sheetStatus(v[2]);
    const mapping = reviewed.get(key);
    const source = mapping ? sourceById.get(mapping.property_id) : sourceByUrl.get(sourceKey(v[5]));
    const notes = [v[7], v[9], v[12]].map((x) => String(x ?? '')).join('\n');
    const permanentSkip = /USER PERMANENT SKIP|NEVER RETRY/i.test(notes);
    const disposition = String(v[26] ?? '');
    const exception = disposition === 'Accepted exception';
    // Never infer verified identity from free text, a code, a populated URL,
    // a Verified maintenance cell or an accepted waiver. Review an explicit
    // seller/item/source manifest first, pinned to the original full Sheet row.
    if (mapping && (mapping.row_sha256 !== digest(row.cells ?? v)
        || mapping.source_url !== v[5] || mapping.code !== v[6]
        || !source || source.marketplace_code !== mapping.code)) throw new Error('Reviewed mapping drift/conflict; no import.');
    const matched = Boolean(mapping);
    const productReview = nonProperty.get(key);
    if (productReview && (productReview.row_sha256 !== digest(row.cells ?? v)
        || sourceKey(v[5]) || !['', 'N/A', '-'].includes(String(v[6] ?? '')))) {
      throw new Error('Non-property classification conflicts with exact Sheet row/source.');
    }
    const product = Boolean(productReview);
    const classification = matched ? 'mapped_property' : product ? 'non_property' : 'unmatched_property';
    const evidence = `https://docs.google.com/spreadsheets/d/${SHEET_ID}/edit#gid=${SHEET_TAB_ID}&range=A${row.row}:AB${row.row}`;
    records.push({ key, account: account.account, seller_id: account.facebookSellerId, item_id: id,
      marketplace_url: v[1], sheet_row: row.row, source_url: v[5] ?? '', code: v[6] ?? '',
      classification, property_id: matched ? Number(source.id) : null, status, status_raw: v[2],
      observed_at: verifiedAt, disposition, permanent_skip: permanentSkip, accepted_exception: exception,
      evidence_url: evidence, row_sha256: digest(row.cells ?? v),
      ...(matched ? { mapping_basis: mapping.basis } : { hold: product ? null : 'Mapping not verified by URL/code alone; preserve candidate and do not retry skipped items.' }),
    });
  }
  if ([...reviewed.keys(), ...nonProperty.keys()].some((key) => ![...seen.values()].includes(key))) throw new Error('Reviewed manifest contains an item absent from this snapshot.');
  for (const account of enabled) {
    const old = profiles.get(account.account);
    const offers = new Map((old?.offers ?? []).map((o) => [itemId(o.marketplace_url), o]));
    if (offers.size !== (old?.offers ?? []).length) throw new Error('Duplicate existing item; reconcile without dropping history.');
    const recordsForAccount = records.filter((r) => r.account === account.account);
    const unmatched = new Set(old?.unmatched_offer_urls ?? []); const products = new Set(old?.non_property_offer_urls ?? []);
    const observations = [];
    for (const r of recordsForAccount) {
      const row = rows.find((x) => x.row === r.sheet_row); const v = row.values; const previous = offers.get(r.item_id);
      if (previous && r.property_id !== previous.property_id) throw new Error(`Existing exact-item mapping conflict at Sheet row ${r.sheet_row}; no overwrite.`);
      if (previous?.verified_at && Date.parse(previous.verified_at) > Date.parse(r.observed_at)
          && (previous.status !== r.status || (previous.title && previous.title !== (v[10] || v[4])))) throw new Error('Sheet would overwrite a newer web status/title.');
      const obs = { marketplace_url: r.marketplace_url, seller_id: r.seller_id, classification: r.classification,
        status: r.status, original_title: v[4], title: v[10] || v[4],
        basis: `Historical Sheet reconciliation; original evidence retained in ${r.evidence_url}. ${String(v[7] ?? '').slice(0, 320)}`,
        verified_at: r.observed_at, evidence_urls: [r.evidence_url],
        permanent_skip: r.permanent_skip, accepted_exception: r.accepted_exception, disposition: r.disposition };
      if (!obs.original_title || !obs.title) throw new Error('Missing original/current title; do not invent one.');
      if (r.classification === 'mapped_property') {
        const first = [previous?.first_observed_at, r.observed_at].filter(Boolean).sort()[0];
        offers.set(r.item_id, { ...(previous ?? {}), property_id: r.property_id, marketplace_url: r.marketplace_url,
          mapping_verified: true, status: previous?.verified_at && Date.parse(previous.verified_at) > Date.parse(r.observed_at) ? previous.status : r.status,
          code: r.code, original_title: previous?.original_title ?? obs.original_title, title: obs.title, mapping_basis: obs.basis,
          verified_at: previous?.verified_at && Date.parse(previous.verified_at) > Date.parse(r.observed_at) ? previous.verified_at : r.observed_at,
          first_observed_at: first, evidence_urls: [...new Set([...(previous?.evidence_urls ?? []), r.evidence_url])],
          permanent_skip: r.permanent_skip || previous?.permanent_skip === true,
          accepted_exception: r.accepted_exception || previous?.accepted_exception === true,
        });
        unmatched.delete(r.marketplace_url); products.delete(r.marketplace_url);
      } else if (r.classification === 'non_property') products.add(r.marketplace_url);
      else unmatched.add(r.marketplace_url);
      observations.push(obs);
    }
    const originalTimes = recordsForAccount.map((r) => r.observed_at).sort();
    if (!originalTimes.length) throw new Error('Each configured profile requires explicit Sheet coverage.');
    const missing = [...offers.values()].filter((o) => !recordsForAccount.some((r) => r.item_id === itemId(o.marketplace_url))).map((o) => o.marketplace_url);
    const currentObservations = new Set(observations.map(digest));
    const historicalObservations = [...new Map([...(old?.audit_observation_history ?? []), ...(old?.audit_observations ?? [])]
      .filter((o) => !currentObservations.has(digest(o))).map((o) => [digest(o), o])).values()];
    // Importing a historical Sheet is not a current complete owner audit. Never
    // refresh the profile timestamp or open publication capacity from this import.
    const p = { ...(old ?? {}), account: account.account, facebook_url: account.facebookUrl,
      seller_id: account.facebookSellerId, complete: false, verified_at: old?.verified_at ?? originalTimes[0],
      offers: [...offers.values()], unmatched_offer_urls: [...unmatched], non_property_offer_urls: [...products],
      audit_observations: observations, audit_observation_history: historicalObservations, candidate_count: observations.length,
      active_count: observations.filter((o) => o.status === 'active').length,
      coverage_evidence_urls: [...new Set([...(old?.coverage_evidence_urls ?? []), `https://docs.google.com/spreadsheets/d/${SHEET_ID}/edit#gid=${SHEET_TAB_ID}`])],
      missing_historical_offer_urls: missing, reconciliation_hold: 'Historical Sheet imported; complete fresh owner audit still required. Preserve skips; do not restamp or reopen them.',
    };
    profiles.set(account.account, p);
    report.push({ account: account.account, seller_id: p.seller_id, sheet_rows: observations.length,
      mapped: p.offers.length, unmatched: p.unmatched_offer_urls.length, non_property: p.non_property_offer_urls.length,
      permanent_skips: recordsForAccount.filter((r) => r.permanent_skip).length,
      accepted_exceptions: recordsForAccount.filter((r) => r.accepted_exception).length,
      missing_web_only: missing.length, complete: false });
  }
  result.marketplace_inventory = { ...(result.marketplace_inventory ?? {}), version: 'listing-execution-v1', profiles: [...profiles.values()] };
  const receipt = { version: RECONCILIATION_VERSION, spreadsheet_id: SHEET_ID, sheet_id: SHEET_TAB_ID,
    read_at: readAt, sheet_rows: records.length, sheet_snapshot_sha256: digest(rows),
    reviewed_manifest_sha256: digest({ reviewedMappings, reviewedNonProperty }),
    ledger_history_sha256: digest(ledger.assignments), records, report,
    status: 'historical_reconciled_owner_refresh_required', no_facebook_actions: true };
  // Retain every previous receipt (including references to rows that disappear
  // later); absence is never deletion or permission to erase history/waivers.
  const prior = result.marketplace_sheet_reconciliation;
  if (prior?.sheet_snapshot_sha256 === receipt.sheet_snapshot_sha256
      && prior?.reviewed_manifest_sha256 === receipt.reviewed_manifest_sha256) return { ledger: structuredClone(ledger), receipt: prior, changed: false };
  result.marketplace_sheet_reconciliation_history = [...(result.marketplace_sheet_reconciliation_history ?? []), ...(prior ? [prior] : [])];
  result.marketplace_sheet_reconciliation = receipt;
  if (digest(result.assignments) !== digest(ledger.assignments)) throw new Error('Assignment history changed.');
  return { ledger: result, receipt, changed: true };
}
