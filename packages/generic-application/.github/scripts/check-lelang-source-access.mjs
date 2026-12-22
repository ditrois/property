#!/usr/bin/env node

import __runtimeData from "../../resources/runtime-data.cjs";

// Read-only preflight. This deliberately never calls the production ingest API.
import { setDefaultResultOrder } from 'node:dns';

setDefaultResultOrder('ipv4first');

const headers = {
  accept: 'application/json',
  origin: 'https://lelang.go.id',
  referer: 'https://lelang.go.id/',
  'accept-language': 'id-ID,id;q=0.9,en;q=0.8',
  'user-agent': 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/124 Safari/537.36',
};

async function get(url) {
  const response = await fetch(url, { headers, signal: AbortSignal.timeout(45_000) });
  if (!response.ok) throw new Error(`${new URL(url).host} returned HTTP ${response.status}`);
  return response;
}

const params = new URLSearchParams({
  limit: '1',
  dcp: 'true',
  province: 'e11a4bd9-edb9-4ba1-8676-10252a79e1ca',
  urutan: 'termurah',
  page: '1',
});
['Tanah', 'Ruko', 'Rumah', 'Pabrik', 'Hotel dan Villa'].forEach((category, index) => {
  params.append(`namakategori[${index}]`, category);
});

// Keep the media probe independent of catalogue access: GitHub-hosted runners
// may be blocked by one official hostname but allowed by the other.
const samplePhotoUrl = __runtimeData.text("extension.javascript.JS_b6fc3b26b4f9a0eb54617104");
const result = {};
const errors = [];

try {
  const catalogue = await (await get(`https://api.lelang.go.id/api/v1/landing-page/katalog-lot-lelang?${params}`)).json();
  const lot = catalogue.data?.[0];
  const id = lot?.lotLelangId ?? lot?.id;
  if (!id) throw new Error('Official catalogue returned no usable lot ID.');
  const detail = await (await get(`https://api.lelang.go.id/api/v1/landing-page/info/${encodeURIComponent(id)}`)).json();
  result.catalogue = 'reachable';
  result.detail = 'reachable';
  result.lot_id = String(id);
  result.catalogue_page_count = Number(catalogue.totalPage ?? 0);
  result.detail_photos = (detail.data?.photos ?? lot.photos ?? []).length;
} catch (error) {
  result.catalogue_or_detail = 'unreachable';
  errors.push(`catalogue/detail: ${error?.cause?.code ?? error?.message ?? String(error)}`);
}

try {
  const photo = await get(samplePhotoUrl);
  const photoBytes = (await photo.arrayBuffer()).byteLength;
  if (!photoBytes) throw new Error('Official photo returned an empty body.');
  result.photo = 'reachable';
  result.photo_bytes = photoBytes;
  result.photo_content_type = photo.headers.get('content-type');
} catch (error) {
  result.photo = 'unreachable';
  errors.push(`photo: ${error?.cause?.code ?? error?.message ?? String(error)}`);
}

console.log(JSON.stringify(result));
if (errors.length > 0) throw new Error(errors.join('; '));
