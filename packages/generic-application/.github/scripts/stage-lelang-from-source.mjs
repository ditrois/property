#!/usr/bin/env node

// Run on an authorized source-accessible device. This only writes a local
// archive; it does not call the Ditrois production ingest API.
import { createHash } from 'node:crypto';
import { setDefaultResultOrder } from 'node:dns';
import { createReadStream, createWriteStream } from 'node:fs';
import { rename, stat } from 'node:fs/promises';
import { once } from 'node:events';
import { finished } from 'node:stream/promises';
import { createGzip } from 'node:zlib';
import { assertCompleteLelangItems, assertLelangIdsPreserved, fetchLelangCatalogue } from './lelang-source-catalogue.mjs';

setDefaultResultOrder('ipv4first');

const outputPath = process.argv[2];
if (!outputPath?.endsWith('.json.gz')) {
  throw new Error('Usage: node stage-lelang-from-source.mjs /absolute/path/lelang-sync-payload.json.gz');
}

const headers = {
  accept: 'application/json',
  origin: 'https://lelang.go.id',
  referer: 'https://lelang.go.id/',
  'accept-language': 'id-ID,id;q=0.9,en;q=0.8',
  'user-agent': 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/124 Safari/537.36',
};

async function get(url, kind) {
  let lastError;
  for (let attempt = 1; attempt <= 4; attempt += 1) {
    try {
      const response = await fetch(url, { headers, signal: AbortSignal.timeout(45_000) });
      if (!response.ok) throw new Error(`HTTP ${response.status}`);
      return response;
    } catch (error) {
      lastError = error;
      if (attempt < 4) await new Promise((resolve) => setTimeout(resolve, attempt * 2_000));
    }
  }
  throw new Error(`${kind} failed after four attempts: ${lastError?.cause?.code ?? lastError?.message ?? String(lastError)}`);
}

function photoUrls(item) {
  const candidates = item.photos ?? item.foto ?? item.images ?? item.gambar ?? item.fotos ?? [];
  return [...new Set((Array.isArray(candidates) ? candidates : [candidates]).map((entry) => {
    if (typeof entry === 'string') return entry;
    return entry?.file?.fileUrl ?? entry?.fileUrl ?? entry?.url ?? entry?.path ?? entry?.src ?? entry?.foto ?? '';
  }).filter(Boolean).map((url) => {
    if (/^https?:\/\//iu.test(url)) return url;
    return `https://file.lelang.go.id${String(url).replace(/^\/uploads\//u, '/lelang/').replace(/^\/+/, '/')}`;
  }))];
}

async function mapLimited(values, limit, transform) {
  const result = new Array(values.length);
  let cursor = 0;
  async function worker() {
    while (cursor < values.length) {
      const index = cursor++;
      result[index] = await transform(values[index], index);
    }
  }
  await Promise.all(Array.from({ length: Math.min(limit, values.length) }, () => worker()));
  return result;
}

const source = await fetchLelangCatalogue(async (url) => (await get(url, 'catalogue')).json(), { log: console.log });
const catalogue = source.items;
const totalPages = source.pages;
const totalItems = source.source_total;
const ids = assertCompleteLelangItems(catalogue, totalItems);

const enriched = await mapLimited(catalogue, 8, async (listing) => {
  const id = String(listing.lotLelangId ?? listing.id);
  const detail = await (await get(`https://api.lelang.go.id/api/v1/landing-page/info/${encodeURIComponent(id)}`, `detail ${id}`)).json();
  if (!detail.data || typeof detail.data !== 'object' || Array.isArray(detail.data)) throw new Error(`Missing official detail for ${id}.`);
  return { ...listing, ...detail.data };
});
assertLelangIdsPreserved(catalogue, enriched);

let mediaCount = 0;
let mediaBytes = 0;
async function prepare(item) {
  const photos = await mapLimited(photoUrls(item), 4, async (url) => {
    const response = await get(url, `photo ${url}`);
    const contentType = response.headers.get('content-type') ?? '';
    if (!contentType.toLowerCase().startsWith('image/')) throw new Error(`Non-image response for ${url}: ${contentType}`);
    const bytes = Buffer.from(await response.arrayBuffer());
    if (!bytes.length) throw new Error(`Empty photo response for ${url}.`);
    mediaCount += 1;
    mediaBytes += bytes.length;
    return { url, base64: bytes.toString('base64'), content_type: contentType };
  });
  return photos.length ? { ...item, _photo_payloads: photos } : item;
}

const temporaryPath = `${outputPath}.partial`;
const gzip = createGzip({ level: 6 });
const file = createWriteStream(temporaryPath, { flags: 'wx' });
gzip.pipe(file);
async function write(chunk) {
  if (!gzip.write(chunk)) await once(gzip, 'drain');
}

await write(`{"pages":${totalPages},"source_total":${totalItems},"source_strategy":${JSON.stringify(source.source_strategy)},"catalogue_requests":${source.catalogue_requests},"fetched_at":${JSON.stringify(new Date().toISOString())},"items":[`);
// Bound media in memory while preserving the official catalogue order.
const pending = new Map();
for (let index = 0; index < Math.min(4, enriched.length); index += 1) {
  pending.set(index, prepare(enriched[index]));
}
for (let index = 0; index < enriched.length; index += 1) {
  const prepared = await pending.get(index);
  pending.delete(index);
  if (index + 4 < enriched.length) pending.set(index + 4, prepare(enriched[index + 4]));
  await write(`${index ? ',' : ''}${JSON.stringify(prepared)}`);
  if ((index + 1) % 10 === 0 || index + 1 === enriched.length) {
    console.log(`Staged ${index + 1}/${enriched.length} lots; ${mediaCount} photos`);
  }
}
gzip.end(']}');
await finished(file);
await rename(temporaryPath, outputPath);

const checksum = createHash('sha256');
for await (const chunk of createReadStream(outputPath)) checksum.update(chunk);
console.log(JSON.stringify({
  archive: outputPath,
  pages: totalPages,
  source_total: totalItems,
  source_strategy: source.source_strategy,
  catalogue_requests: source.catalogue_requests,
  unique_ids: ids.length,
  media_count: mediaCount,
  media_bytes: mediaBytes,
  archive_bytes: (await stat(outputPath)).size,
  sha256: checksum.digest('hex'),
}));
