#!/usr/bin/env node

import __runtimeData from "../../resources/runtime-data.cjs";

// Read-only verification after an official source-accessible sync.
import { setDefaultResultOrder } from 'node:dns';
import { assertCompleteLelangItems, fetchLelangCatalogue } from './lelang-source-catalogue.mjs';
import { privatePropertyReader } from './private-property-api.mjs';
import { isMirroredAuctionPhoto } from './auction-media-origin.mjs';

setDefaultResultOrder('ipv4first');

const earliestSync = Date.parse(process.argv[2] ?? '');
if (!Number.isFinite(earliestSync)) {
  throw new Error('Usage: node verify-lelang-production.mjs 2026-10-18T10:34:00Z');
}
// Fail before any source request when the existing service token is absent.
// The ingest token / GitHub identity is deliberately NOT a read credential.
const readProduction = privatePropertyReader({ token: process.env.DEVI_API_TOKEN || process.env.API_WRITE_TOKEN });

async function getJson(url) {
  const response = await fetch(url, { signal: AbortSignal.timeout(45_000) });
  if (!response.ok) throw new Error(`${new URL(url).host} returned HTTP ${response.status}`);
  return response.json();
}

const catalogue = await fetchLelangCatalogue(getJson);
const source = catalogue.items;
const sourcePages = catalogue.pages;
const sourceTotal = catalogue.source_total;
const sourceIds = assertCompleteLelangItems(source, sourceTotal);

const production = [];
let productionPages = 0;
let productionTotal = 0;
for (let page = 1; page === 1 || page <= productionPages; page += 1) {
  const result = await readProduction(`${__runtimeData.text("extension.javascript.JS_30ed73806112de087ae2ef0d")}${page}`);
  if (page === 1) {
    productionPages = Number(result.meta?.last_page);
    productionTotal = Number(result.meta?.total);
  }
  if (!Array.isArray(result.data) || Number(result.meta?.last_page) !== productionPages || Number(result.meta?.total) !== productionTotal) {
    throw new Error(`Production pagination changed or failed at page ${page}.`);
  }
  production.push(...result.data);
}
if (production.length !== productionTotal || new Set(production.map((item) => item.id)).size !== production.length) {
  throw new Error('Production API returned incomplete pages or duplicate row IDs.');
}

const byExternalId = new Map(production.map((item) => [String(item.external_id ?? ''), item]));
const missing = [];
const stale = [];
const unmirrored = [];
const photos = new Set();
for (const lot of source) {
  const row = byExternalId.get(String(lot.id));
  if (!row) { missing.push(lot.id); continue; }
  if (Date.parse(row.last_synced_at ?? '') < earliestSync || !Number.isFinite(Date.parse(row.last_synced_at ?? ''))) {
    stale.push(lot.id);
  }
  const expectedPhotos = new Set((lot.photos ?? []).map((photo) => photo?.file?.fileUrl ?? photo?.fileUrl ?? photo?.url).filter(Boolean));
  const actualPhotos = Array.isArray(row.photos) ? row.photos : [];
  if (actualPhotos.length < expectedPhotos.size || actualPhotos.some((url) => !isMirroredAuctionPhoto(url))) unmirrored.push(lot.id);
  actualPhotos.forEach((url) => photos.add(url));
}
if (missing.length || stale.length || unmirrored.length) {
  throw new Error(`Production mismatch: missing=${missing.length} stale=${stale.length} unmirrored=${unmirrored.length}; sample=${[...missing, ...stale, ...unmirrored].slice(0, 5).join(',')}`);
}

const photoUrls = [...photos];
let cursor = 0;
let photoFailures = 0;
async function photoWorker() {
  while (cursor < photoUrls.length) {
    const url = photoUrls[cursor++];
    let verified = false;
    let lastError;
    for (let attempt = 1; attempt <= 3 && !verified; attempt += 1) {
      try {
        const response = await fetch(url, { method: 'HEAD', redirect: 'error', signal: AbortSignal.timeout(30_000) });
        if (!response.ok || !String(response.headers.get('content-type')).startsWith('image/')) {
          throw new Error(`HTTP ${response.status}`);
        }
        verified = true;
      } catch (error) {
        lastError = error;
        if (attempt < 3) await new Promise((resolve) => setTimeout(resolve, 1_000 * attempt));
      }
    }
    if (!verified) {
      photoFailures += 1;
      console.warn(`Photo HEAD failed after 3 attempts: ${url} ${lastError?.message ?? String(lastError)}`);
    }
  }
}
await Promise.all(Array.from({ length: 16 }, () => photoWorker()));
if (photoFailures) throw new Error(`${photoFailures} production photo URL(s) failed HEAD verification.`);

console.log(JSON.stringify({
  source_pages: sourcePages,
  source_strategy: catalogue.source_strategy,
  catalogue_requests: catalogue.catalogue_requests,
  source_total: sourceTotal,
  source_unique_ids: sourceIds.length,
  production_pages: productionPages,
  production_total: productionTotal,
  production_unique_row_ids: production.length,
  current_source_rows_fresh: source.length,
  mirrored_photo_urls_verified_http_200: photoUrls.length,
  failed_photo_urls: photoFailures,
  production_status_counts: Object.fromEntries([...new Set(production.map((row) => row.status))].map((status) => [status, production.filter((row) => row.status === status).length])),
  newest_last_synced_at: production.map((row) => row.last_synced_at).filter(Boolean).sort().at(-1),
}));
