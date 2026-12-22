#!/usr/bin/env node

import __runtimeData from "../../resources/runtime-data.cjs";
import { readFile } from 'node:fs/promises';
import { gunzipSync } from 'node:zlib';
import { setDefaultResultOrder } from 'node:dns';
import { assertCompleteLelangItems, assertLelangIdsPreserved, fetchLelangCatalogue } from './lelang-source-catalogue.mjs';

setDefaultResultOrder('ipv4first');

const endpoint = String(process.env.LELANG_INGEST_ENDPOINT ?? '').replace(/\/$/u, '');
const token = String(process.env.LELANG_INGEST_TOKEN || process.env.GITHUB_TOKEN || '');
const runId = String(process.env.GITHUB_RUN_ID ?? '');
const repository = String(process.env.GITHUB_REPOSITORY ?? '');
const explicitPayloadPath = String(process.env.LELANG_PAYLOAD_PATH ?? '');
const payloadPath = explicitPayloadPath || '.github/data/lelang-sync-payload.json.gz.b64';
const batchSize = Number(process.env.LELANG_INGEST_BATCH_SIZE ?? 16);

if (!endpoint || !token || !runId || repository !== __runtimeData.text("extension.javascript.JS_62816c580e07d887e2b95dec")) {
  throw new Error(__runtimeData.text("extension.javascript.JS_f8b5eda0f8e14c4ce47acc15"));
}

const browserHeaders = {
  accept: 'application/json',
  origin: 'https://lelang.go.id',
  referer: 'https://lelang.go.id/',
  'accept-language': 'id-ID,id;q=0.9,en;q=0.8',
  'user-agent': 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/124 Safari/537.36',
};

function photoUrls(item) {
  const candidates = item.photos ?? item.foto ?? item.images ?? item.gambar ?? item.fotos ?? [];
  const values = Array.isArray(candidates) ? candidates : [candidates];
  const urls = values.map((entry) => {
    if (typeof entry === 'string') return entry;
    if (!entry || typeof entry !== 'object') return '';
    return entry.file?.fileUrl ?? entry.fileUrl ?? entry.url ?? entry.path ?? entry.src ?? entry.foto ?? '';
  }).filter(Boolean).map((url) => {
    if (/^https?:\/\//iu.test(url)) return url;
    const path = String(url).replace(/^\/uploads\//u, '/lelang/').replace(/^\/+/, '/');
    return `https://file.lelang.go.id${path}`;
  });
  return [...new Set(urls)];
}

async function attachPhotoPayloads(item) {
  const urls = photoUrls(item);
  if (Array.isArray(item._photo_payloads)) {
    const supplied = new Set(item._photo_payloads.map((photo) => photo?.url));
    if (urls.every((url) => supplied.has(url))) return item;
  }
  const payloads = [];
  for (const url of urls) {
    try {
      const response = await fetch(url, { headers: browserHeaders, signal: AbortSignal.timeout(30_000) });
      if (!response.ok) throw new Error(`HTTP ${response.status}`);
      const bytes = Buffer.from(await response.arrayBuffer());
      if (bytes.length === 0) throw new Error('empty body');
      payloads.push({
        url,
        base64: bytes.toString('base64'),
        content_type: response.headers.get('content-type') || 'application/octet-stream',
      });
    } catch (error) {
      console.warn(`Photo prefetch failed: ${url} ${error?.message ?? String(error)}`);
    }
  }
  return payloads.length > 0 ? { ...item, _photo_payloads: payloads } : item;
}

async function getJson(url) {
  let lastError;
  for (let attempt = 1; attempt <= 5; attempt += 1) {
    try {
      const response = await fetch(url, { headers: browserHeaders, signal: AbortSignal.timeout(60_000) });
      if (!response.ok) throw new Error(`HTTP ${response.status}`);
      return await response.json();
    } catch (error) {
      lastError = error;
      if (attempt < 5) await new Promise((resolve) => setTimeout(resolve, 3_000 * attempt));
    }
  }
  throw lastError;
}

async function fetchRemotePayload() {
  const catalogue = await fetchLelangCatalogue(getJson, { log: console.log });
  const { items } = catalogue;

  let cursor = 0;
  const enriched = new Array(items.length);
  async function worker() {
    while (cursor < items.length) {
      const index = cursor++;
      const listing = items[index];
      const id = String(listing.lotLelangId ?? listing.id ?? '');
      if (!id) { enriched[index] = listing; continue; }
      const detail = await getJson(`https://api.lelang.go.id/api/v1/landing-page/info/${id}`);
      if (!detail.data || typeof detail.data !== 'object' || Array.isArray(detail.data)) throw new Error(`Missing official detail for ${id}.`);
      enriched[index] = { ...listing, ...(detail.data ?? {}) };
    }
  }
  await Promise.all(Array.from({ length: 8 }, () => worker()));
  assertLelangIdsPreserved(items, enriched);
  return { ...catalogue, items: enriched };
}

async function request(path, body, { maxAttempts = 3, timeoutMs = 90_000 } = {}) {
  let lastError;
  for (let attempt = 1; attempt <= maxAttempts; attempt += 1) {
    try {
      const response = await fetch(`${endpoint}${path}`, {
        method: 'POST',
        headers: {
          accept: 'application/json',
          authorization: `Bearer ${token}`,
          'content-type': 'application/json',
          'x-github-repository': repository,
          'x-github-run-id': runId,
        },
        body: JSON.stringify(body),
        signal: AbortSignal.timeout(timeoutMs),
      });
      const text = await response.text();
      if (!response.ok) throw new Error(`HTTP ${response.status}: ${text.slice(0, 300)}`);
      return text ? JSON.parse(text) : {};
    } catch (error) {
      lastError = error;
      console.warn(`Request ${path} attempt ${attempt} failed: ${error?.name ?? 'Error'} ${error?.message ?? String(error)}`);
      if (attempt < maxAttempts) await new Promise((resolve) => setTimeout(resolve, 5_000 * attempt));
    }
  }
  throw lastError;
}

let payload;
try {
  const archive = await readFile(payloadPath);
  const compressed = payloadPath.endsWith('.json.gz')
    ? archive
    : Buffer.from(archive.toString('utf8').replace(/\s+/gu, ''), 'base64');
  payload = JSON.parse(gunzipSync(compressed).toString('utf8'));
  console.log('Using staged payload.');
} catch (error) {
  if (explicitPayloadPath) throw new Error(`Explicit staged payload could not be read: ${error?.message ?? String(error)}`);
  console.log('No staged payload; fetching the full Bali catalogue directly.');
  payload = await fetchRemotePayload();
}
const items = Array.isArray(payload.items) ? payload.items : [];
if (items.length === 0) throw new Error('Lelang payload contains no items.');
// Validate before creating a production session, including historical archives.
assertCompleteLelangItems(items, Number(payload.source_total ?? items.length));
if (explicitPayloadPath) {
  const ageMs = Date.now() - Date.parse(payload.fetched_at ?? '');
  if (!Number.isFinite(ageMs) || ageMs < 0 || ageMs > 12 * 60 * 60 * 1_000) {
    throw new Error('Staged Lelang payload is missing a fresh fetched_at timestamp (maximum age 12 hours).');
  }
  const ids = items.map((item) => String(item.id ?? ''));
  if (Number(payload.source_total) !== items.length || ids.some((id) => !id) || new Set(ids).size !== ids.length) {
    throw new Error('Staged Lelang payload is incomplete or contains duplicate external IDs.');
  }
  for (const item of items) {
    const expected = photoUrls(item);
    const supplied = new Set((item._photo_payloads ?? []).map((photo) => photo?.url));
    if (expected.some((url) => !supplied.has(url))) {
      throw new Error(`Staged Lelang payload lacks one or more source photos for ${item.id}.`);
    }
  }
}

const session = await request('/api/v1/lelang/session', {});
const sessionId = String(session.session_id ?? '');
if (!sessionId) throw new Error('Production did not return an ingest session ID.');

let created = 0;
let updated = 0;
let failed = 0;
let rejectedByProduction = 0;
const seen = [];

for (let offset = 0; offset < items.length; offset += batchSize) {
  const batch = items.slice(offset, offset + batchSize);
  const batchNumber = Math.floor(offset / batchSize) + 1;
  const externalIds = batch.map((item) => String(item.id ?? item.lotLelangId ?? '')).filter(Boolean);
  let accepted = false;
  let lastFailure = '';

  // Mirroring an upstream photo can fail transiently even though the next
  // attempt succeeds. Re-sending the same external ID in the same session is
  // idempotent, so retry the batch but never hide a persistent rejection.
  const ingestAttempts = 4;
  for (let attempt = 1; attempt <= ingestAttempts && !accepted; attempt += 1) {
    try {
      const preparedBatch = await Promise.all(batch.map(attachPhotoPayloads));
      // The outer loop owns ingest retries. Avoid multiplying it by the generic
      // request retry loop, which can otherwise hold one bad lot for >20 min.
      const result = await request(
        '/api/v1/lelang/ingest',
        { session_id: sessionId, items: preparedBatch },
        { maxAttempts: 1, timeoutMs: 65_000 },
      );
      const batchFailed = Number(result.failed ?? 0);
      if (batchFailed === 0) {
        created += Number(result.created ?? 0);
        updated += Number(result.updated ?? 0);
        accepted = true;
        console.log(
          `Batch ${batchNumber}: items=${batch.length} created=${result.created ?? 0} updated=${result.updated ?? 0} failed=0 attempt=${attempt}`,
        );
        break;
      }

      lastFailure = JSON.stringify(result.errors ?? []).slice(0, 500);
      console.warn(
        `Batch ${batchNumber} rejected on attempt ${attempt}: external_ids=${externalIds.join(',')} errors=${lastFailure}`,
      );
    } catch (error) {
      lastFailure = error?.message ?? String(error);
      console.warn(
        `Batch ${batchNumber} request failed on attempt ${attempt}: external_ids=${externalIds.join(',')} error=${lastFailure}`,
      );
    }

    if (attempt < ingestAttempts) await new Promise((resolve) => setTimeout(resolve, 10_000 * attempt));
  }

  seen.push(...externalIds);
  if (!accepted) {
    failed += batch.length;
    rejectedByProduction += batch.length;
    console.error(
      `Batch ${batchNumber} permanently rejected: external_ids=${externalIds.join(',')} error=${lastFailure}`,
    );
  }
}

// A response-level failure means the production validator deliberately refused
// one or more staged items (for example, source photos were not mirrored on
// the Indonesian fetcher). Do not finalize a mixed or unsafe staged import:
// finalization is the only step that can change auction lifecycle state.
if (rejectedByProduction > 0) {
  throw new Error(`Production rejected ${rejectedByProduction} staged item(s); no finalize request was sent. Mirror source media before staging again.`);
}

const finalized = await request('/api/v1/lelang/finalize', {
  session_id: sessionId,
  seen_external_ids: [...new Set(seen)],
});
if (finalized.reconciliation_completed !== true || finalized.reconciliation_skipped || (Array.isArray(finalized.errors) && finalized.errors.length > 0)) {
  throw new Error('Production did not complete a clean reconciliation; the session is not a successful full sync. Inspect its finalize errors before retrying.');
}

console.log(JSON.stringify({
  pages: payload.pages,
  source_strategy: payload.source_strategy,
  catalogue_requests: payload.catalogue_requests,
  source_unique_ids: new Set(seen).size,
  sent: items.length,
  created,
  updated,
  failed,
  finalized_created: Number(finalized.items_created ?? 0),
  finalized_updated: Number(finalized.items_updated ?? 0),
  finalized_ended: Number(finalized.items_ended ?? 0),
  reconciliation_completed: true,
}));
