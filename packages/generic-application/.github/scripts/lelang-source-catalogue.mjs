// The price-sorted API can repeat a boundary row across otherwise full pages.
// Never deduplicate that response and silently omit the displaced lot.
const CATALOGUE_URL = 'https://api.lelang.go.id/api/v1/landing-page/katalog-lot-lelang';
const CATEGORIES = ['Tanah', 'Ruko', 'Rumah', 'Pabrik', 'Hotel dan Villa'];
const PROVINCE = 'e11a4bd9-edb9-4ba1-8676-10252a79e1ca';
const PAGE_SIZE = 16;
const MAX_SINGLE_PAGE = 1_000;

export function assertCompleteLelangItems(items, expected) {
  if (!Array.isArray(items) || !Number.isInteger(expected) || expected < 1) {
    throw new Error('Official catalogue requires a nonempty array and positive source total.');
  }
  const ids = items.map((item) => {
    const id = item?.id;
    return typeof id === 'string' || (typeof id === 'number' && Number.isFinite(id))
      ? String(id).trim() : '';
  });
  if (items.length !== expected || ids.some((id) => !id) || new Set(ids).size !== expected) {
    throw new Error(`Official catalogue incomplete: received=${items.length} expected=${expected} unique=${new Set(ids).size} missing_ids=${ids.filter((id) => !id).length}.`);
  }
  return ids;
}

export function assertLelangIdsPreserved(before, after) {
  const expected = assertCompleteLelangItems(before, before.length);
  const actual = assertCompleteLelangItems(after, before.length);
  if (actual.some((id, index) => id !== expected[index])) {
    throw new Error('Detail enrichment changed an official catalogue ID.');
  }
}

function url(limit, page) {
  const params = new URLSearchParams({ limit: String(limit), dcp: 'true', province: PROVINCE, urutan: 'termurah', page: String(page) });
  CATEGORIES.forEach((category, index) => params.append(`namakategori[${index}]`, category));
  return `${CATALOGUE_URL}?${params}`;
}

function metadata(result) {
  const total = Number(result?.totalItem);
  const pages = Number(result?.totalPage);
  if (!Number.isInteger(total) || total < 1 || !Number.isInteger(pages) || pages < 1 || pages > 10_000 || !Array.isArray(result?.data)) {
    throw new Error('Official catalogue returned invalid or empty pagination metadata.');
  }
  return { total, pages };
}

export async function fetchLelangCatalogue(getJson, { log = () => {} } = {}) {
  const first = await getJson(url(PAGE_SIZE, 1));
  const { total, pages } = metadata(first);
  log(`Catalogue probe: total=${total} pages=${pages}`);

  // A bounded single response avoids unstable price-tie page boundaries. The
  // server must actually return the complete advertised set, not clamp the limit.
  if (pages > 1 && total <= MAX_SINGLE_PAGE) {
    const snapshot = await getJson(url(total, 1));
    const actual = metadata(snapshot);
    if (actual.total !== total || actual.pages !== 1) {
      throw new Error('Official catalogue changed or did not honor the complete-snapshot limit.');
    }
    assertCompleteLelangItems(snapshot.data, total);
    log(`Catalogue snapshot: ${total} unique lots in 1 page`);
    return { items: snapshot.data, pages: 1, source_total: total, catalogue_requests: 2, source_strategy: 'single_page_snapshot' };
  }

  const items = [...first.data];
  log(`Catalogue page 1/${pages}: ${first.data.length} lots`);
  for (let page = 2; page <= pages; page += 1) {
    const result = await getJson(url(PAGE_SIZE, page));
    const actual = metadata(result);
    if (actual.total !== total || actual.pages !== pages || !result.data.length) {
      throw new Error(`Official catalogue changed or returned an empty page at ${page}.`);
    }
    items.push(...result.data);
    log(`Catalogue page ${page}/${pages}: ${result.data.length} lots`);
  }
  assertCompleteLelangItems(items, total);
  return { items, pages, source_total: total, catalogue_requests: pages, source_strategy: 'validated_pagination' };
}
