import { createHash } from 'node:crypto';
import { buildMarketplaceCaption, priceLabel, assertSafeCaption } from './fb-marketplace-caption.mjs';

export const MAX_PUBLICATIONS_PER_PROPERTY_PROFILE = 3;
export const MAX_ACTIVE_PER_PROPERTY = MAX_PUBLICATIONS_PER_PROPERTY_PROFILE;
export const INVENTORY_MAX_AGE_MS = 24 * 60 * 60 * 1000;
export const VARIANT_VERSION = 'marketplace-variants-v1';
export const OFFER_STATES = ['active', 'under_review', 'rejected', 'unknown', 'sold', 'out_of_stock', 'deleted'];
export const PLANNING_HOLD_VERSION = 'marketplace-planning-holds-v1';
const TERMINAL = new Set(['sold', 'out_of_stock', 'deleted']);

export function sourceHash(property, account) {
  return createHash('sha256').update(JSON.stringify({
    title: property.title, code: property.marketplace_code, type: property.type,
    price: property.price, total: property.price_total, per: property.price_per,
    ...(property.hide_price === true ? { hide_price: true } : {}),
    location: property.location, specs: property.specs,
    primary: property.primary_image, images: property.marketplace_images, whatsapp: account.whatsapp,
  })).digest('hex');
}

export function planningHoldSourceHash(property, account) {
  return createHash('sha256').update(JSON.stringify({ property_id: Number(property.id),
    source_hash: sourceHash(property, account), category: property.category ?? null,
    description: property.description ?? null })).digest('hex');
}

export function itemId(value) {
  try {
    const url = new URL(value);
    return ['www.facebook.com', 'web.facebook.com', 'facebook.com', 'm.facebook.com'].includes(url.hostname)
      && url.protocol === 'https:' ? url.pathname.match(/^\/marketplace\/item\/([1-9]\d*)\/?$/)?.[1] ?? null : null;
  } catch { return null; }
}

function photoKey(value) {
  try {
    const path = new URL(value).pathname;
    return path.match(/\/property\/photos\/.+$/)?.[0] ?? path;
  } catch { return value; }
}

// Explicit operator-reviewed possibility sets, NOT verified property mappings.
// Unknown/unbounded identity still holds the whole profile. A waiver by itself
// never supplies scope, freshness, publication history, or a free capacity slot.
export function scopedPlanningHolds(profile, account, now = new Date()) {
  const rows = profile.planning_holds ?? [];
  const byItem = new Map();
  const propertyIds = new Set();
  if (!Array.isArray(rows)) return { reason: 'Scope hold inventaris tidak valid; rekonsiliasi sebelum reservasi.' };
  const known = new Map((profile.offers ?? []).map((offer) => [itemId(offer.marketplace_url), offer]));
  const unmatched = new Set((profile.unmatched_offer_urls ?? []).map(itemId));
  for (const row of rows) {
    if (!row || typeof row !== 'object' || Array.isArray(row)) return { reason: 'Scope hold inventaris tidak valid.' };
    const id = itemId(row.marketplace_url);
    const reviewed = Date.parse(row.reviewed_at);
    const [year, month, day] = String(row.reviewed_at ?? '').slice(0, 10).split('-').map(Number);
    if (row.version !== PLANNING_HOLD_VERSION || !id || byItem.has(id)
        || (!known.has(id) && !unmatched.has(id))
        || !account.facebookSellerId || row.seller_id !== account.facebookSellerId
        || (profile.seller_id && profile.seller_id !== row.seller_id)
        || row.scope_complete !== true || !Array.isArray(row.possible_property_ids)
        || row.possible_property_ids.length === 0
        || row.possible_property_ids.some((value) => !Number.isSafeInteger(value) || value < 1)
        || new Set(row.possible_property_ids).size !== row.possible_property_ids.length
        || (known.has(id) && !row.possible_property_ids.includes(known.get(id).property_id))
        || !Array.isArray(row.reviewed_unrelated_properties)
        || row.reviewed_unrelated_properties.some((source) => !source || !Number.isSafeInteger(source.property_id)
          || source.property_id < 1 || row.possible_property_ids.includes(source.property_id)
          || !/^[a-f0-9]{64}$/.test(source.source_hash ?? ''))
        || new Set(row.reviewed_unrelated_properties.map((source) => source.property_id)).size !== row.reviewed_unrelated_properties.length
        || typeof row.reason !== 'string' || !row.reason.trim()
        || !/^\d{4}-\d{2}-\d{2}T.+(?:Z|[+-]\d{2}:\d{2})$/.test(row.reviewed_at ?? '')
        || !Number.isFinite(reviewed) || reviewed > now.getTime()
        || month < 1 || month > 12 || day < 1 || day > new Date(Date.UTC(year, month, 0)).getUTCDate()
        || !Array.isArray(row.evidence_urls) || !row.evidence_urls.length
        || row.evidence_urls.some((url) => typeof url !== 'string'
          || !/^https:\/\/(?:github\.com\/ditrois\/|docs\.google\.com\/spreadsheets\/d\/)[^\s]+$/.test(url))) {
      return { reason: 'Scope hold inventaris tidak valid/tidak lengkap; jangan menebak properti atau menghapus history.' };
    }
    byItem.set(id, row);
    row.possible_property_ids.forEach((value) => propertyIds.add(value));
  }
  return { byItem, propertyIds };
}

export function propertyPlanningHoldReason(holds, account, propertyId, sourceProperty = null) {
  if (holds.propertyIds.has(Number(propertyId))) {
    return 'Properti mungkin terkait tawaran legacy/unmatched yang ditahan; tidak boleh reservasi atau upload baru.';
  }
  if ([...holds.byItem.values()].some((hold) => {
    const reviewed = hold.reviewed_unrelated_properties.find((row) => row.property_id === Number(propertyId));
    return !sourceProperty || !reviewed || reviewed.source_hash !== planningHoldSourceHash(sourceProperty, account);
  })) {
    return 'Sumber properti baru/berubah belum dibuktikan tidak terkait setiap legacy hold; review ulang tanpa menebak mapping.';
  }
  return null;
}

export function profileInventory(ledger, account, now = new Date()) {
  const profiles = ledger.marketplace_inventory?.profiles;
  if (!Array.isArray(profiles)) return { reason: 'Inventaris lengkap profil belum diverifikasi.' };
  const matches = profiles.filter((profile) => profile.account === account.account);
  if (matches.length !== 1) return { reason: 'Inventaris profil hilang atau ambigu.' };
  const profile = matches[0];
  const reconciliation = ledger.marketplace_sheet_reconciliation;
  if (reconciliation) {
    if (reconciliation.version !== 'marketplace-sheet-reconciliation-v1' || !Array.isArray(reconciliation.records)) {
      return { reason: 'Receipt rekonsiliasi spreadsheet tidak valid; jangan menebak inventaris.' };
    }
    for (const row of reconciliation.records.filter((r) => r.account === account.account && r.classification !== 'non_property')) {
      if (row.seller_id !== account.facebookSellerId || itemId(row.marketplace_url) !== row.item_id) {
        return { reason: 'Identitas seller/item pada receipt spreadsheet tidak valid.' };
      }
      const offer = (profile.offers ?? []).find((o) => itemId(o.marketplace_url) === row.item_id);
      if (row.classification === 'unmatched_property' && !offer) {
        if (!(profile.unmatched_offer_urls ?? []).some((url) => itemId(url) === row.item_id)) {
          return { reason: 'History/hold spreadsheet hilang dari register web; ketiadaan bukan bukti slot kosong.' };
        }
        continue;
      }
      if (row.seller_id !== account.facebookSellerId || !offer
          || (row.property_id !== null && offer.property_id !== row.property_id)
          || (row.permanent_skip && offer.permanent_skip !== true)
          || (row.accepted_exception && offer.accepted_exception !== true)) {
        return { reason: 'Mapping/history/waiver spreadsheet belum selaras dengan register web; rekonsiliasi sebelum reservasi.' };
      }
    }
  }
  const verified = Date.parse(profile.verified_at);
  if (profile.facebook_url !== account.facebookUrl || profile.complete !== true
      || !Number.isFinite(verified) || verified > now.getTime() || now.getTime() - verified > INVENTORY_MAX_AGE_MS
      || !Array.isArray(profile.offers) || !Array.isArray(profile.unmatched_offer_urls)) return { reason: 'Identitas/inventaris profil belum lengkap atau verifikasi lebih dari 24 jam.' };
  const holds = scopedPlanningHolds(profile, account, now);
  if (holds.reason) return holds;
  const ids = new Set();
  const counts = new Map();
  for (const candidate of profiles) {
    for (const row of candidate.offers ?? []) {
      const id = itemId(row.marketplace_url);
      if (id) counts.set(id, (counts.get(id) ?? 0) + 1);
    }
    for (const url of [...(candidate.unmatched_offer_urls ?? []), ...(candidate.non_property_offer_urls ?? [])]) {
      const id = itemId(url);
      if (id) counts.set(id, (counts.get(id) ?? 0) + 1);
    }
  }
  if (profile.non_property_offer_urls !== undefined
      && (!Array.isArray(profile.non_property_offer_urls)
        || profile.non_property_offer_urls.some((url) => !itemId(url) || counts.get(itemId(url)) !== 1))) {
    return { reason: 'Klasifikasi nonproperti belum valid atau URL tumpang tindih.' };
  }
  for (const url of profile.unmatched_offer_urls) {
    const id = itemId(url);
    if (!id || counts.get(id) !== 1 || !holds.byItem.has(id)) {
      return { reason: 'Tawaran unmatched belum memiliki scope hold konservatif lengkap; rekonsiliasi sebelum reservasi.' };
    }
  }
  for (const offer of profile.offers) {
    const id = itemId(offer.marketplace_url);
    if (!id || ids.has(id) || counts.get(id) !== 1 || !Number.isInteger(offer.property_id) || offer.property_id < 1
        || offer.mapping_verified !== true || !OFFER_STATES.includes(offer.status)
        || (offer.variant && !['A', 'B', 'C'].includes(offer.variant))
        || (offer.photo_urls !== undefined && (!Array.isArray(offer.photo_urls)
          || offer.photo_urls.some((url) => typeof url !== 'string' || !url.startsWith('https://'))))) {
      return { reason: 'Inventaris memiliki URL/status/mapping tawaran tidak valid atau duplikat.' };
    }
    ids.add(id);
  }
  return { profile, planning_holds: holds };
}

export function propertyCapacity(ledger, account, propertyId, now = new Date(), sourceProperty = null) {
  const inventory = profileInventory(ledger, account, now);
  if (inventory.reason) return { ...inventory, occupied: MAX_PUBLICATIONS_PER_PROPERTY_PROFILE, variants: [], covers: [] };
  const holdReason = propertyPlanningHoldReason(inventory.planning_holds, account, propertyId, sourceProperty);
  if (holdReason) return { reason: holdReason, occupied: MAX_PUBLICATIONS_PER_PROPERTY_PROFILE, variants: [], covers: [] };
  const matching = inventory.profile.offers.filter((offer) => offer.property_id === Number(propertyId));
  const offers = new Map(matching.map((offer) => [itemId(offer.marketplace_url), offer]));
  const live = matching.filter((offer) => !TERMINAL.has(offer.status));
  // Published/submitted item identities remain consumed across all dates.
  // Sold/out-of-stock/deleted is not permission to create a fourth offer.
  let occupied = matching.length;
  const variants = matching.map((offer) => offer.variant).filter(Boolean);
  const covers = matching.map((offer) => offer.photo_urls?.[0]).filter(Boolean);
  let reason = live.some((offer) => offer.status !== 'active') ? 'Tawaran masih review, ditolak, atau status belum pasti.' : null;
  if (live.some((offer) => !offer.variant || !offer.photo_urls?.length)) reason = 'Varian/cover listing lama belum dicocokkan; jangan membuat pengganti.';
  const names = new Set([account.account, ...(account.aliases ?? [])]);
  for (const [index, row] of ledger.assignments.entries()) {
    if (!names.has(row.account) || Number(row.property_id) !== Number(propertyId)) continue;
    if (row.facebook_url && row.facebook_url !== account.facebookUrl) reason = 'Identitas profil reservasi berubah; rekonsiliasi sebelum posting.';
    const id = itemId(row.marketplace_url ?? row.url);
    if (id && offers.has(id)) continue; // Exact verified inventory overrides only that offer's historical rows.
    const neverSubmitted = !id && !row.submitted_at && !row.published_at && !row.post_attempted_at;
    if (neverSubmitted && ['cancelled', 'skipped', 'unavailable', 'deleted'].includes(row.status)) continue;
    // No missing/404/search result is evidence that an old offer is inactive.
    if (id && offers.has(`ledger:${id}`)) continue;
    offers.set(id ? `ledger:${id}` : `reservation:${index}`, row);
    occupied++;
    if (row.variant) variants.push(row.variant);
    if (row.content?.photos?.[0]) covers.push(row.content.photos[0]);
    if (row.approval_status === 'rejected' || row.approval_status === 'under_review'
        || row.status !== 'assigned' || !row.variant || !row.content) {
      reason = 'Reservasi/tawaran historis belum direkonsiliasi ke inventaris terverifikasi.';
    }
  }
  return { occupied, variants, covers, reason: reason ?? (occupied >= MAX_PUBLICATIONS_PER_PROPERTY_PROFILE ? 'Batas tiga listing/reservasi lintas seluruh history sudah tercapai; jangan upload lagi.' : null) };
}

export function buildVariant(property, account, variant, usedCovers = []) {
  if (!/^(?=.*[A-Z])(?=.*[2-9])[A-HJ-NP-Z2-9]{3}$/.test(property.marketplace_code ?? '')) {
    throw new Error('Kode publik properti belum tersedia/valid.');
  }
  if (!['A', 'B', 'C'].includes(variant)) throw new Error('Varian tidak valid.');
  if (!Array.isArray(property.marketplace_images)) throw new Error('Daftar foto properti khusus Marketplace belum tersedia; jangan memakai galeri dokumen/denah.');
  const actual = property.marketplace_images;
  const candidates = [...new Set([...(actual.includes(property.primary_image) ? [property.primary_image] : []), ...actual].filter((url) => (
    typeof url === 'string' && url.startsWith('https://')
  )))];
  const seenPhotos = new Set();
  const images = candidates.filter((url) => {
    const key = photoKey(url);
    if (seenPhotos.has(key)) return false;
    seenPhotos.add(key); return true;
  });
  const cover = images.find((url) => !usedCovers.some((used) => photoKey(used) === photoKey(url)));
  if (!cover) throw new Error('Foto cover autentik berbeda tidak tersedia; tahan varian tambahan.');
  const photos = [cover, ...images.filter((url) => url !== cover)].slice(0, 5);
  // Distinct real source views, never a transformed/recompressed duplicate.
  if (variant !== 'A' && photos.length > 2) photos.pop();
  const base = String(property.title).trim();
  const land = Number(property.specs?.land_area_m2);
  const titles = {
    A: base,
    B: `${priceLabel(property)} — ${base}`,
    C: `${land > 0 ? `LT ${new Intl.NumberFormat('id-ID').format(land)} m²` : property.type === 'Disewakan' ? 'Disewakan' : 'Dijual'} — ${base}`,
  };
  const suffix = ` [${property.marketplace_code}-${variant}]`;
  const title = `${Array.from(titles[variant]).slice(0, 100 - suffix.length).join('').trimEnd()}${suffix}`;
  assertSafeCaption(`${title}\n${account.whatsapp}`, account.whatsapp);
  let description = buildMarketplaceCaption(property, account);
  // Preserve every canonical fact/contact while varying section order and wording.
  const lines = description.split('\n\n');
  if (variant === 'B') description = [lines[0], ...lines.slice(2), lines[1]].join('\n\n');
  if (variant === 'C') description = [lines[0], lines[3], lines[1], lines[2], ...lines.slice(4)].join('\n\n');
  const closing = { A: 'Silakan hubungi untuk informasi properti dan jadwal survei.', B: 'Tanyakan detail dan ketersediaan jadwal kunjungan melalui WhatsApp.', C: 'Hubungi nomor di atas untuk konfirmasi informasi dan rencana survei.' };
  description = description.replace('Hubungi WhatsApp untuk informasi lengkap dan jadwal survei lokasi.', closing[variant]);
  description += `\n\nReferensi: ${property.marketplace_code}-${variant}`;
  assertSafeCaption(description, account.whatsapp);
  const content = { version: VARIANT_VERSION, source_hash: sourceHash(property, account), title, description, photos };
  return { ...content, hash: createHash('sha256').update(JSON.stringify(content)).digest('hex') };
}

export function nextReservationContent(ledger, account, property, now = new Date()) {
  const capacity = propertyCapacity(ledger, account, property.id, now, property);
  if (capacity.reason) return { reason: capacity.reason };
  const variant = ['A', 'B', 'C'].find((value) => !capacity.variants.includes(value));
  if (!variant) return { reason: 'Seluruh varian sedang digunakan.' };
  try { return { variant, content: buildVariant(property, account, variant, capacity.covers) }; }
  catch (error) { return { reason: error.message }; }
}

export function assertReservationContent(assignment, property, account) {
  const content = assignment.content;
  if (!content || !['A', 'B', 'C'].includes(assignment.variant)
      || assignment.public_code !== property.marketplace_code || assignment.facebook_url !== account.facebookUrl
      || content.source_hash !== sourceHash(property, account)
      || typeof content.title !== 'string' || !content.title.endsWith(` [${assignment.public_code}-${assignment.variant}]`)
      || Array.from(content.title).length > 100 || typeof content.description !== 'string'
      || !Array.isArray(content.photos) || content.photos.length < 1 || content.photos.length > 5
      || new Set(content.photos).size !== content.photos.length
      || content.photos.some((url) => !property.marketplace_images?.includes(url))) {
    throw new Error('Reserved content/source/profile changed; review before publishing.');
  }
  // MySQL JSON normalizes object-key order. Reconstruct the exact original v1
  // payload order instead of hashing the database's serialization order. Values,
  // photo-array order and the original stored hash remain immutable. Reject
  // unknown fields rather than silently excluding them from verification.
  const keys = ['version', 'source_hash', 'title', 'description', 'photos', 'hash'];
  const saved = { version: content.version, source_hash: content.source_hash,
    title: content.title, description: content.description, photos: content.photos };
  if (Object.keys(content).length !== keys.length || Object.keys(content).some((key) => !keys.includes(key))
      || createHash('sha256').update(JSON.stringify(saved)).digest('hex') !== content.hash) {
    throw new Error('Reserved content hash changed; review instead of retrying.');
  }
  assertSafeCaption(content.description, account.whatsapp);
  assertSafeCaption(`${content.title}\n${account.whatsapp}`, account.whatsapp);
}
