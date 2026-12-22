#!/usr/bin/env node

import __runtimeData from "../../resources/runtime-data.cjs";
/**
 * Reserve within the hard daily and lifetime caps per Marketplace account and create one
 * consolidated daily issue containing publish-ready, account-safe instructions.
 */
import { readFile, writeFile } from 'node:fs/promises';
import {
  CAPTION_VERSION,
  marketplaceLocation,
  locationLabel,
  priceAmount,
  marketplaceFieldPrice,
} from './fb-marketplace-caption.mjs';
import {
  MAX_UPLOADS_PER_ACCOUNT_PER_DAY,
  dailyAccountCapacity,
  postingHistoryByAccount,
  isNewPropertyForDate,
  newPropertiesForDate,
  planAccountSelection,
  seededRandom,
} from './fb-marketplace-selection.mjs';
import {
  migrateLegacyGroupShareRecord,
} from './fb-marketplace-group-accounting.mjs';
import { resolveRenderableAssignments } from './fb-marketplace-reservation-resolution.mjs';
import { nextReservationContent, profileInventory, assertReservationContent, propertyPlanningHoldReason } from './fb-marketplace-variants.mjs';
import {
  DAILY_MARKETPLACE_TITLE_PREFIX,
  isDailyMarketplaceIssue,
  findPreviousOpenMarketplaceIssue,
} from './fb-marketplace-issue-guard.mjs';

const API_BASE = process.env.PROPERTY_API_BASE ?? __runtimeData.text("extension.javascript.JS_9dfd63628c63924e73fb31b2");
const LEDGER_PATH = process.env.LEDGER_PATH ?? '.github/data/fb-marketplace-ledger.json';
const ACCOUNTS_PATH = process.env.ACCOUNTS_PATH ?? '.github/data/fb-marketplace-accounts.json';
const REPOSITORY = process.env.GITHUB_REPOSITORY;
const GITHUB_TOKEN = process.env.GITHUB_TOKEN;
const DRY_RUN = process.env.DRY_RUN === '1';
const NEW_PROPERTY_CHECK_ONLY = process.env.NEW_PROPERTY_CHECK_ONLY === '1';
const ISSUE_BODY_PATH = process.env.ISSUE_BODY_PATH;
const TODAY = process.env.TASK_DATE ?? witaDate();
const PHOTO_COUNT = 5;
const PREFIX = DAILY_MARKETPLACE_TITLE_PREFIX;

if (!REPOSITORY || (!GITHUB_TOKEN && !DRY_RUN)) throw new Error('GITHUB_REPOSITORY and GITHUB_TOKEN are required.');

function witaDate() {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Makassar', year: 'numeric', month: '2-digit', day: '2-digit',
  }).formatToParts(new Date());
  const get = (type) => parts.find((part) => part.type === type)?.value;
  return `${get('year')}-${get('month')}-${get('day')}`;
}

function formatDateTitle() {
  const date = new Date(`${TODAY}T00:00:00Z`);
  const weekdays = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
  const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  return `${weekdays[date.getDay()]}, ${date.getDate()} ${months[date.getMonth()]} ${date.getFullYear()}`;
}

function formatLongRupiah(value) {
  return `Rp${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value ?? 0))}`;
}

async function readJson(path) {
  return JSON.parse(await readFile(path, 'utf8'));
}

async function readLedger() {
  try {
    const parsed = await readJson(LEDGER_PATH);
    if (!Array.isArray(parsed.assignments)) throw new Error('Ledger assignments missing; refusing to reset history.');
    return { ...parsed, assignments: parsed.assignments };
  } catch (error) {
    if (error.code === 'ENOENT') return { version: 1, assignments: [] };
    throw error;
  }
}

async function readAccounts() {
  const parsed = await readJson(ACCOUNTS_PATH);
  // Retain retired identities for historical ledgers and unrelated tasks,
  // without reserving or rendering new daily Marketplace work for them.
  const accounts = (parsed.accounts ?? []).filter((account) => account.dailyMarketplaceEnabled !== false);
  if (accounts.length !== 3) throw new Error('Daily Marketplace configuration must contain exactly three active accounts.');
  for (const account of accounts) {
    for (const key of ['account', 'assignee', 'socialMediaCreatorId', 'chromeProfile', 'facebookName', 'facebookUrl', 'whatsapp']) {
      if (!account[key]) throw new Error(`Missing ${key} for Marketplace account ${account.account ?? '(unknown)'}.`);
    }
  }
  return accounts;
}

async function fetchJson(url, options = {}) {
  const response = await fetch(url, options);
  if (!response.ok) throw new Error(`Request failed (${response.status}) for ${url}`);
  return response.json();
}

async function fetchAllPages(url) {
  const items = [];
  for (let page = 1; ; page += 1) {
    const separator = url.includes('?') ? '&' : '?';
    const payload = await fetchJson(`${url}${separator}page=${page}&per_page=100`);
    items.push(...(payload.data ?? []));
    if (!payload.meta || page >= Number(payload.meta.last_page ?? 1)) return items;
  }
}

async function github(path, options = {}) {
  return fetchJson(`https://api.github.com${path}`, {
    ...options,
    headers: {
      Accept: 'application/vnd.github+json', Authorization: `Bearer ${GITHUB_TOKEN}`,
      'X-GitHub-Api-Version': '2022-11-28', ...(options.headers ?? {}),
    },
  });
}

async function listDailyIssues() {
  const issues = await github(`/repos/${REPOSITORY}/issues?state=all&labels=fb-marketplace&per_page=100`);
  return issues.filter(isDailyMarketplaceIssue);
}

function isEligible(property) {
  return property.hide_price !== true
    && Number.isInteger(Number(property.id))
    && Array.isArray(property.images) && property.images.length >= 1
    && Number(property.price ?? 0) > 0
    && typeof property.title === 'string' && property.title.trim() !== ''
    && property.is_verified !== false;
}

function marketplaceComposerChecklist() {
  return '- [ ] Alur Marketplace: pilih **Barang dijual** → kategori **Lain-lain** → kondisi **Baru**. **Jangan pilih Garden**.';
}

function propertyBlock(assignment, account, index) {
  const property = assignment.property;
  assertReservationContent(assignment, property, account);
  const { photos, description: caption, title } = assignment.content;
  const photoChecklist = photos.map((url, photoIndex) => `    - [ ] Foto ${photoIndex + 1}: ${url}`).join('\n');

  const selectionReason = assignment.selection_reason === 'new-property'
    ? '**Properti baru hari ini — hanya bila kapasitas, inventaris, dan foto memenuhi syarat**'
    : '**Pilihan fallback acak — unik antar akun pada tanggal ini**';

  return `#### ${index + 1}. ${property.title}

- [ ] Alasan pemilihan: ${selectionReason}
- [ ] Sumber operasional: [Property #${property.id}](${property.url}) — **jangan salin URL atau Property ID ke caption**
- [ ] Judul Marketplace: \`${title}\`
- [ ] Referensi publik: **${assignment.public_code}-${assignment.variant}** (wajib utuh di akhir judul). Slot tidak boleh ditambah untuk menghindari review/penolakan.
- [ ] Harga kolom Marketplace: **${formatLongRupiah(marketplaceFieldPrice(property))}**\n${marketplaceComposerChecklist()}
- [ ] Harga sebenarnya: **${formatLongRupiah(priceAmount(property))}**. Aturan user 26 Oktober 2026: jika harga pembanding **> Rp999.999.999**, isi field **harga / 1.000** (hapus tiga nol); jika **<= Rp999.999.999**, jangan diskalakan. Ini representasi field yang diharapkan, bukan diskon atau blocker harga dengan sendirinya. Judul yang memuat harga dan caption tetap menyebut harga sebenarnya penuh beserta basis/periode; jangan menyalin angka field terskala ke teks harga. Jika nilai yang diharapkan ditolak/tidak tersimpan, catat exact error dan tahan tanpa pembulatan atau retry buta.
- [ ] Lokasi kanonis: **${locationLabel(property)}**
- [ ] Lokasi Marketplace: gunakan fallback berurutan dari lokasi kanonis: **desa/kelurahan → kecamatan → kabupaten/kota → Bali**. Mulai dengan **${marketplaceLocation(property)}**; bila Facebook tidak menyediakan hasil Bali yang valid, lanjutkan satu tingkat ke parent berikutnya sampai menemukan hasil yang benar. Pilih hasil pertama yang masih berada dalam hierarki kanonis dan selalu tolak nama yang sama di luar Bali (contoh: Beng tidak boleh menjadi Bengaluru). Catat level fallback yang dipilih; ketiadaan hasil desa bukan alasan untuk melewati posting selama parent yang benar tersedia.
- [ ] Upload **${photos.length} foto autentik** berikut (maksimum 5). **Foto 1 adalah cover varian yang telah disiapkan**, berbeda dari cover varian aktif lain pada profil yang sama:
${photoChecklist}
- [ ] Salin caption kanonis berikut **persis**, tanpa URL, ID internal, nomor lain, atau teks tambahan:

\`\`\`text
${caption}
\`\`\`

- [ ] Sebelum setiap submit: baca ulang exact profil dan hitung seluruh upload baru hari WITA ini, termasuk task lama, task lain dan upload manual/nonproperti. Maksimal **3 upload per profil per hari**, bukan 3 per issue/run. Jika sudah 3, STOP dan tunda sisa ke hari berikutnya; edit/renew listing lama bukan upload baru.
- [ ] Baca ulang seluruh history properti ini pada profil yang benar. Maksimal **3 listing properti/profil lintas seluruh tanggal**; jika sudah 3 pernah diterbitkan/submitted, **jangan upload lagi**, walaupun hari berganti atau offer lama Sold/out-of-stock/deleted. Reservasi/review/hasil submit belum pasti tetap menahan kapasitas. Jangan hapus offer untuk membuka slot. Jika status tidak pasti atau muncul warning duplikat, tahan dan rekonsiliasi, jangan submit ulang. Cocokkan ${photos.length} thumbnail, cover varian, kode akhir judul, harga, lokasi, dan WA **${account.whatsapp}**.
- [ ] Jika URL tawaran untuk reservasi ini sudah tercatat/terlihat, verifikasi URL tersebut dan **jangan submit lagi**. Setelah crash, baca ulang inventori sebelum retry.
- [ ] Setelah terbit, buka **Penawaran Anda** dan verifikasi listing Marketplace pada akun yang benar: status, judul, harga, lokasi, dan URL.
- [ ] Catat URL Marketplace, status, waktu submit yang benar-benar diketahui, waktu verifikasi, dan ID listing pada exact reservasi ledger/komentar issue; lanjutkan checklist approval → ledger → spreadsheet di bawah, **tanpa repost**.`;
}

function accountSection(account, assignments) {
  const properties = assignments.map((assignment, index) => propertyBlock(assignment, account, index)).join('\n\n');
  return `## Akun FB Marketplace: **${account.account}**

- Chrome profile: **${account.chromeProfile}**
- Facebook wajib: [${account.facebookName}](${account.facebookUrl})
- WhatsApp caption wajib: **${account.whatsapp}**
- Reservasi aman hari ini: **${assignments.length} listing**; **maksimum ${MAX_UPLOADS_PER_ACCOUNT_PER_DAY} upload baru per profil per hari WITA**, bukan minimum atau kuota wajib. Upload dari task/tanggal reservasi lain dan upload manual juga harus dihitung sebelum submit. Setiap properti maksimal 3 listing/reservasi per profil lintas seluruh history; foto cover mengikuti varian. Tujuan task: **Facebook Marketplace saja**.

${properties}`;
}

function issuePayload(assignmentsByAccount, accounts) {
  const totalAssignments = [...assignmentsByAccount.values()].reduce((total, assignments) => total + assignments.length, 0);
  const body = `Halo @${[...new Set(accounts.map((account) => account.assignee))].join(' @')},

Kerjakan hanya reservasi di bawah dengan identitas Facebook yang tepat. **Jangan melampaui 3 upload baru per profil per hari WITA**; bila batas harian tercapai, tunda sisa ke hari berikutnya tanpa membuat ulang reservasi/issue atau mengklaim selesai. Caption sudah disusun dari pola Buffer; jangan menulis ulang secara bebas.

## Kontrak kualitas wajib

- [ ] Verifikasi URL Facebook aktif sesuai akun sebelum read/write.
- [ ] Gunakan paket foto autentik varian, maksimum 5. Jangan membuat foto/overlay atau mengubah harga/fakta untuk mengelabui warning. Foto tidak cukup berarti tahan varian tambahan.
- [ ] Caption harus sama dengan blok kanonis, memuat WA akun, dan **tidak boleh** memuat URL, Property ID, API/GitHub/ledger, catatan internal, atau nomor telepon lain.
- [ ] Semua listing properti memakai composer **Barang dijual → Lain-lain → Baru** seperti implementasi tiga akun aktif saat ini. **Garden dilarang**. Tanah tetap selalu memakai harga per are.
- [ ] Lokasi Facebook wajib berada di Bali dan dipilih dengan fallback hierarkis **desa/kelurahan → kecamatan → kabupaten/kota → Bali**; gunakan opsi paling spesifik yang tersedia dan jangan memilih hanya berdasarkan kemiripan nama.
- [ ] Dua batas terpisah: **maksimum 3 upload baru per profil per hari WITA** dan **maksimum 3 listing properti yang sama per profil lintas seluruh history**. Sudah 3 pernah diterbitkan/submitted pada properti/profil itu = **jangan upload lagi**. Sold/out-of-stock/deleted, hari baru, run ulang atau issue berbeda tidak mereset batas properti. Reservasi/review dan hasil submit belum pasti tetap menahan slot. Batas internal ini bukan izin Facebook untuk listing duplikat.
- [ ] Hold legacy/unmatched berlaku per properti hanya dengan scope konservatif lengkap yang direview pada register: jangan reservasi/upload properti mana pun dalam possible_property_ids. Kandidat lain harus punya reviewed_unrelated_properties dengan hash sumber saat ini untuk setiap hold; sumber baru/berubah ditahan sampai review, bukan lolos karena belum ada di daftar. Skip/accepted exception bukan mapping atau slot bebas. Scope hilang/tidak dapat dibatasi tetap menahan profil. Inventaris owner lengkap ≤24 jam dan kedua batas tiga tetap wajib; jangan membuka permanent skips demi freshness.
- [ ] Properti baru diprioritaskan untuk ketiga akun aktif hanya jika inventaris, kapasitas dan media lolos; bukan wajib tiga varian sekaligus.
- [ ] Prioritas properti baru tidak boleh melampaui batas harian tiga. Kelebihan kandidat ditunda tanpa reservasi tambahan; setelah properti baru, pilih yang belum pernah diposting, kemudian acak dari kandidat aman. Boleh kurang dari tiga/nol bila tidak aman; fallback tetap unik antar akun pada tanggal ini.
- [ ] "Belum pernah diposting" dihitung per profil dari seluruh mapped item dan bukti submit historis, termasuk manual, Sold/OOS/deleted, review/rejected dan alias akun yang terverifikasi; bukan hanya tawaran aktif/approved. Habiskan kandidat aman yang belum pernah diposting sebelum memilih listing kedua/ketiga. Waiver/skip dan penghapusan tidak menghapus history; observasi lama tidak berubah menjadi approval/tanggal publikasi baru.
- [ ] Facebook Marketplace adalah satu-satunya tujuan publikasi dalam task ini. Verifikasi listing di Penawaran Anda sebelum menutup issue.

${accounts.map((account) => accountSection(account, assignmentsByAccount.get(account.account) ?? [])).join('\n\n')}${__runtimeData.text("extension.javascript.JS_7165cc8daefb0658dae06531")}${totalAssignments}/${totalAssignments} listing** terverifikasi di Penawaran Anda dengan akun, judul, lokasi, harga, dan status yang sesuai.
- [ ] Bedakan selesai submit dari approval. Semua hasil yang sudah approved/active wajib menyelesaikan ledger + Sheet readback sebelum ditandai handoff selesai. Jika masih review, laporkan exact URL/status, ledger readback dan follow-up pada worklist privat/pemeliharaan mingguan yang ada; jangan mengklaim approved atau Sheet selesai.
- [ ] Scheduler berikutnya tetap memutakhirkan hasil approved/rejected pada ledger walaupun issue harian sudah ditutup, lalu menambahkan hanya approved active ke spreadsheet. Ikuti checklist follow-up di atas; **jangan repost**.

Issue ini dibuat otomatis oleh \`daily-fb-marketplace-tasks.yml\`. Caption version: \`${CAPTION_VERSION}\`.`;

  return {
    title: `${PREFIX}, ${formatDateTitle()} — Semua akun`, body,
    assignees: [...new Set(accounts.map((account) => account.assignee))],
    labels: ['fb-marketplace', 'daily-task', 'AI task'],
  };
}

async function upsertIssue(existingIssue, assignmentsByAccount, accounts, reopen) {
  const payload = issuePayload(assignmentsByAccount, accounts);
  if (DRY_RUN) {
    if (ISSUE_BODY_PATH) await writeFile(ISSUE_BODY_PATH, `${payload.body}\n`);
    console.log(`DRY RUN: rendered ${payload.title}.`);
    return;
  }
  if (existingIssue?.state === 'closed' && reopen) payload.state = 'open';
  const path = existingIssue ? `/repos/${REPOSITORY}/issues/${existingIssue.number}` : `/repos/${REPOSITORY}/issues`;
  await github(path, { method: existingIssue ? 'PATCH' : 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
  console.log(`${existingIssue ? 'Updated' : 'Created'} consolidated daily Marketplace issue${existingIssue ? ` #${existingIssue.number}` : ''}.`);
}

const accounts = await readAccounts();
const ledger = await readLedger();
let migratedLegacyGroupRecords = 0;
// Normalize historical evidence only; new issue acceptance is Marketplace-only.
for (const assignment of ledger.assignments) {
  if (migrateLegacyGroupShareRecord(assignment)) migratedLegacyGroupRecords += 1;
}
if (migratedLegacyGroupRecords > 0) {
  console.log(`Marked ${migratedLegacyGroupRecords} legacy Marketplace group-share counts as unverified.`);
}
const dailyIssues = DRY_RUN ? [] : await listDailyIssues();
const title = `${PREFIX}, ${formatDateTitle()} — Semua akun`;
const existingIssue = dailyIssues.find((issue) => issue.title === title);
const previousOpenIssue = findPreviousOpenMarketplaceIssue(dailyIssues, title);
if (!existingIssue && previousOpenIssue) {
  console.log(`Skipped ${title}; previous Marketplace task #${previousOpenIssue.number} is still open: ${previousOpenIssue.title}`);
  process.exit(0);
}
const allProperties = await fetchAllPages(`${API_BASE}/properties?sort=newest`);
const byId = new Map(allProperties.map((property) => [Number(property.id), property]));

// Missing/changed source data is not proof that a reserved offer was never
// submitted. Retain all historical rows until exact owner-side reconciliation.

const eligibleProperties = allProperties.filter(isEligible);
const newProperties = newPropertiesForDate(eligibleProperties, TODAY);
const history = postingHistoryByAccount(ledger, accounts);
const hasTodayAssignments = ledger.assignments.some((assignment) => assignment.date === TODAY);
if (NEW_PROPERTY_CHECK_ONLY && !existingIssue && !hasTodayAssignments && newProperties.length === 0) {
  console.log(`No new eligible property for ${TODAY}; hourly check finished without creating the daily task.`);
  process.exit(0);
}
const newPropertyIds = new Set(newProperties.map((property) => Number(property.id)));
const reservedFallbackToday = new Set(ledger.assignments
  .filter((assignment) => assignment.date === TODAY
    && assignment.selection_reason !== 'new-property'
    && !newPropertyIds.has(Number(assignment.property_id)))
  .map((assignment) => Number(assignment.property_id)));
const assignmentsByAccount = new Map();
ledger.marketplace_planner_report = { date: TODAY, profiles: [] };
let addedAssignments = 0;
const dailyCapacities = new Map(accounts.map((account) => [account.account, dailyAccountCapacity(ledger, account, TODAY)]));
// Do not trim/rewrite a legacy overbooked task or change its publication history
// just to fit the new policy. Hold the whole update before adding reservations.
if (accounts.some((account) => {
  const names = new Set([account.account, ...(account.aliases ?? [])]);
  const existing = ledger.assignments.filter((row) => row.date === TODAY && names.has(row.account));
  return existing.some((row) => row.account !== account.account)
    || (existing.length > 0 && dailyCapacities.get(account.account).reason)
    || existing.length > MAX_UPLOADS_PER_ACCOUNT_PER_DAY
    || (existing.length > 0 && dailyCapacities.get(account.account).occupied > MAX_UPLOADS_PER_ACCOUNT_PER_DAY);
})) {
  ledger.marketplace_planner_report.profiles = accounts.map((account) => ({
    account: account.account, daily_capacity: dailyCapacities.get(account.account),
    blocked: [{ reason: 'Reservasi/history harian lama melampaui batas tiga; pertahankan seluruh assignment/issue dan rekonsiliasi, tanpa upload tambahan atau pemotongan history.' }],
  }));
  await writeFile(LEDGER_PATH, `${JSON.stringify(ledger, null, 2)}\n`);
  console.log('Daily limit reconciliation required; all historical assignments and issue instructions preserved.');
  process.exit(0);
}

for (const account of accounts) {
  const dailyCapacity = dailyCapacities.get(account.account);
  const report = { account: account.account, daily_capacity: dailyCapacity, blocked: [] };
  ledger.marketplace_planner_report.profiles.push(report);
  if (dailyCapacity.reason) {
    report.blocked.push({ reason: dailyCapacity.reason });
    continue;
  }
  const inventory = profileInventory(ledger, account);
  if (inventory.reason) {
    report.blocked.push({ reason: inventory.reason });
    continue;
  }
  const existing = ledger.assignments.filter((assignment) => assignment.date === TODAY && assignment.account === account.account);
  if (existing.some((row) => propertyPlanningHoldReason(inventory.planning_holds, account, Number(row.property_id), byId.get(Number(row.property_id))))) {
    report.blocked.push({ reason: 'Reservasi lama hari ini mungkin terkait legacy hold; pertahankan history/issue dan jangan render atau upload ulang.' });
    continue;
  }
  if (existing.some((row) => !byId.has(Number(row.property_id)) || !isEligible(byId.get(Number(row.property_id))))) {
    report.blocked.push({ reason: 'Sumber reservasi hari ini hilang/tidak eligible; pertahankan history dan rekonsiliasi sebelum menambah tugas.' });
    continue;
  }
  if (existing.some((row) => !row.content || !row.variant)) {
    report.blocked.push({ reason: 'Reservasi hari ini masih format lama; rekonsiliasi manual, jangan ubah instruksi publikasi secara diam-diam.' });
    continue;
  }
  for (const assignment of existing) {
    assignment.caption_version = CAPTION_VERSION;
    assignment.expected_photo_count = assignment.content?.photos?.length ?? assignment.expected_photo_count ?? PHOTO_COUNT;
    assignment.selection_reason = newPropertyIds.has(Number(assignment.property_id)) ? 'new-property' : 'fallback';
  }
  const contentByProperty = new Map();
  const safeProperties = eligibleProperties.filter((property) => {
    const prepared = nextReservationContent(ledger, account, property);
    if (prepared.reason) {
      report.blocked.push({ property_id: Number(property.id), reason: prepared.reason });
      return false;
    }
    contentByProperty.set(Number(property.id), prepared);
    return true;
  });
  const safeIds = new Set(safeProperties.map((property) => Number(property.id)));
  const plan = planAccountSelection({
    properties: safeProperties,
    newProperties: newProperties.filter((property) => safeIds.has(Number(property.id))),
    existingPropertyIds: new Set(existing.map((assignment) => Number(assignment.property_id))),
    accountHistory: history.get(account.account),
    reservedFallbackIds: reservedFallbackToday,
    committedCount: dailyCapacity.occupied,
    random: seededRandom(`${TODAY}:${account.account}`),
  });
  const selected = [...plan.newProperties, ...plan.fallbackProperties];
  const plannedCount = existing.length + selected.length;
  report.planned_count = plannedCount;
  report.deferred_new_property_ids = plan.deferredNewProperties.map((property) => Number(property.id));
  if (dailyCapacity.remaining === 0 || report.deferred_new_property_ids.length) {
    report.blocked.push({ reason: 'Batas maksimum tiga upload/reservasi per profil per hari WITA; kandidat tambahan ditunda, bukan dipaksa masuk issue.' });
  }

  const assignedAt = new Date().toISOString();
  const newAssignments = selected.map((property) => ({
    date: TODAY, account: account.account, assignee: account.assignee,
    property_id: Number(property.id), property_slug: property.slug, property_url: property.url,
    title: property.title, price_per: property.price_per, priority: property.priority,
    selection_reason: isNewPropertyForDate(property, TODAY) ? 'new-property' : 'fallback',
    verified_at: property.verified_at, status: 'assigned', approval_status: 'pending',
    assigned_at: assignedAt, caption_version: CAPTION_VERSION, expected_photo_count: contentByProperty.get(Number(property.id)).content.photos.length,
    public_code: property.marketplace_code,
    facebook_url: account.facebookUrl,
    variant: contentByProperty.get(Number(property.id)).variant,
    content: contentByProperty.get(Number(property.id)).content,
  }));
  for (const assignment of newAssignments) {
    ledger.assignments.push(assignment);
    if (assignment.selection_reason === 'fallback') reservedFallbackToday.add(assignment.property_id);
  }
  addedAssignments += newAssignments.length;
  const combined = resolveRenderableAssignments(
    [...existing, ...newAssignments].map((assignment) => ({
      ...assignment,
      caption_version: CAPTION_VERSION,
      expected_photo_count: assignment.expected_photo_count,
    })),
    byId,
    account.account,
  );
  assignmentsByAccount.set(account.account, combined);
}

if ([...assignmentsByAccount.values()].some((rows) => rows.length > 0) && (!existingIssue || addedAssignments > 0)) {
  await upsertIssue(existingIssue, assignmentsByAccount, accounts, addedAssignments > 0);
} else if (assignmentsByAccount.size === accounts.length) {
  console.log(`No new reservations for ${TODAY}; the existing consolidated issue was left unchanged.`);
}
else console.log('No safe reservations; inspect marketplace_planner_report. No Facebook publication or replacement was attempted.');
await writeFile(LEDGER_PATH, `${JSON.stringify(ledger, null, 2)}\n`);
