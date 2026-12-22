
import __runtimeData from "../../resources/runtime-data.cjs";
const CAPTION_VERSION = 'buffer-marketplace-v3';

export { CAPTION_VERSION };

export function digits(value) {
  return String(value ?? '').replace(/\D/g, '');
}

export function formatDecimal(value) {
  return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(Number(value));
}

export function formatRupiah(value) {
  const amount = Number(value ?? 0);
  if (amount >= __runtimeData.value("extension.javascript.JS_52a5d4a071d82caea8732986")) return `Rp ${formatDecimal(amount / __runtimeData.value("extension.javascript.JS_52a5d4a071d82caea8732986"))} miliar`;
  if (amount >= __runtimeData.value("extension.javascript.JS_6cce36d9f8a9e151b100234a")) return `Rp ${formatDecimal(amount / __runtimeData.value("extension.javascript.JS_6cce36d9f8a9e151b100234a"))} juta`;
  return `Rp ${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(amount)}`;
}

export function locationLabel(property) {
  const raw = String(property.location ?? '').trim();
  if (!raw) return 'Bali';
  const parts = raw.split(/\s*(?:→|>|\/)\s*/).map((part) => part.trim()).filter(Boolean);
  const selected = parts.slice(-4).reverse();
  if (!selected.some((part) => part.toLocaleLowerCase('id-ID') === 'bali')) selected.push('Bali');
  return [...new Set(selected)].join(', ');
}

export function marketplaceLocation(property) {
  const raw = String(property.location ?? '').trim();
  const parts = raw.split(/\s*(?:→|>|\/)\s*/).map((part) => part.trim()).filter(Boolean);
  return parts.at(-1) ?? 'Bali';
}

export function priceAmount(property) {
  if (property.hide_price === true) throw new Error('Harga properti disembunyikan; tahan posting Marketplace yang mewajibkan harga.');
  return Number(property.price_per === 'are' ? property.price : property.price_total ?? property.price);
}

// User-approved numeric-field convention (26 October 2026), not a discount or
// a claim about a universal Facebook limit. Public price wording stays unscaled.
export function marketplaceFieldPrice(property) {
  const amount = priceAmount(property);
  if (!Number.isSafeInteger(amount) || amount <= 0) throw new Error('Verified positive whole-rupiah price required.');
  const field = amount > __runtimeData.value("extension.javascript.JS_bb421fa35db885ce507b0ef5") ? amount / 1_000 : amount;
  if (!Number.isSafeInteger(field)) throw new Error('Scaled Marketplace price is not a whole rupiah; hold instead of rounding.');
  return field;
}

export function priceLabel(property) {
  // A rental transaction does not establish the price period. In particular,
  // a global long-lease price must not be advertised as an annual price.
  // Only the structured per-are basis is available in this feed; preserve it
  // without inventing a monthly/yearly/whole-lease term from the listing type.
  const suffix = property.price_per === 'are' ? '/are' : '';
  return `${formatRupiah(priceAmount(property))}${suffix}`;
}

function cleanValue(value) {
  return String(value ?? '').replace(/https?:\/\/\S+/giu, '').replace(/\s+/g, ' ').trim();
}

function specLines(property) {
  const specs = property.specs ?? {};
  const lines = [];
  const sizes = [];
  if (Number(specs.land_area_m2) > 0) sizes.push(`Luas ${formatDecimal(Number(specs.land_area_m2) / 100)} are`);
  if (Number(specs.building_area_m2) > 0) sizes.push(`LB ${formatDecimal(specs.building_area_m2)} m²`);
  if (sizes.length) lines.push(`• ${sizes.join(' · ')}`);
  const rooms = [];
  if (Number(specs.bedrooms) > 0) rooms.push(`${specs.bedrooms} Kamar Tidur`);
  if (Number(specs.bathrooms) > 0) rooms.push(`${specs.bathrooms} Kamar Mandi`);
  if (rooms.length) lines.push(`• ${rooms.join(', ')}`);
  if (Number(specs.floors) > 0) lines.push(`• ${specs.floors} Lantai`);
  return lines;
}

function tagify(value) {
  return cleanValue(value).replace(/^(kabupaten|kota|kecamatan|desa)\s+/iu, '').replace(/[^a-zA-Z0-9]+/g, '').toLowerCase();
}

function hashtags(property) {
  const values = ['properti', property.type === 'Disewakan' ? 'disewakan' : 'dijual'];
  values.push(...String(property.category ?? '').split(/\s*(?:→|>|\/)\s*/));
  values.push(...String(property.location ?? '').split(/\s*(?:→|>|\/)\s*/).slice(-3));
  values.push('bali');
  return [...new Set(values.map(tagify).filter(Boolean))].map((tag) => `#${tag}`).join(' ');
}

export function buildMarketplaceCaption(property, account) {
  if (!account?.whatsapp) throw new Error(`Nomor WhatsApp belum dikonfigurasi untuk ${account?.account ?? 'akun'}.`);
  const verb = property.type === 'Disewakan' ? 'Disewakan' : 'Dijual';
  const title = cleanValue(property.title);
  const headline = title.toLowerCase().startsWith(verb.toLowerCase()) ? title : `${verb} ${title}`;
  const sections = [headline, `📍 ${locationLabel(property)}`, `💰 ${priceLabel(property)}`, `📱 WA ${account.whatsapp}`];
  const specs = specLines(property);
  if (specs.length) sections.push(`Spesifikasi:\n${specs.join('\n')}`);
  sections.push('Hubungi WhatsApp untuk informasi lengkap dan jadwal survei lokasi.');
  const tags = hashtags(property);
  if (tags) sections.push(tags);
  const caption = sections.flatMap((section) => section.split('\n')).filter(Boolean).join('\n\n');
  assertSafeCaption(caption, account.whatsapp);
  return caption;
}

export function assertSafeCaption(caption, expectedWhatsapp) {
  const forbidden = [
    /https?:\/\//iu,
    /\bproperty\s*id\b/iu,
    /\/api\/v\d+/iu,
    /github\.com/iu,
    /ledger/iu,
    /harga\s+(?:pada|di)\s+(?:kolom|marketplace).*(?:disederhanakan|batas\s+sistem)/iu,
  ];
  for (const pattern of forbidden) {
    if (pattern.test(caption)) throw new Error(`Caption memuat konten terlarang: ${pattern}`);
  }
  const expected = digits(expectedWhatsapp);
  if (!expected || !digits(caption).includes(expected)) throw new Error('Caption tidak memuat WhatsApp akun yang benar.');
  const phoneCandidates = caption.match(/(?:\+?62|0)[\d\s-]{8,}/g) ?? [];
  if (phoneCandidates.some((candidate) => digits(candidate) !== expected)) {
    throw new Error('Caption memuat nomor telepon selain WhatsApp akun yang benar.');
  }
  return true;
}

export function marketplacePhotos(property) {
  const primary = typeof property.primary_image === 'string' ? property.primary_image.trim() : '';
  const sourceImages = Array.isArray(property.images)
    ? property.images.filter((image) => typeof image === 'string' && image.trim() !== '').map((image) => image.trim())
    : [];
  const ordered = [...new Set(primary ? [primary, ...sourceImages] : sourceImages)];
  if (ordered.length === 0) {
    throw new Error(`Property ${property.id} tidak memiliki foto autentik untuk Marketplace.`);
  }
  return ordered.slice(0, 5);
}

// Kept as the public helper name used by the planner. It returns at most five
// source images; when fewer are available, every authentic image is returned.
export function fivePhotos(property) {
  return marketplacePhotos(property);
}
