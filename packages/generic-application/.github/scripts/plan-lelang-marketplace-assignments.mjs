#!/usr/bin/env node

import __runtimeData from "../../resources/runtime-data.cjs";
/**
 * Reserve auction lots per Marketplace account and open one consolidated daily
 * issue with publish-ready, account-safe instructions.
 *
 * The lelang sibling of plan-fb-marketplace-assignments.mjs. The captions,
 * titles, location chains and published deadlines all arrive finished from
 * /api/v1/lelang/marketplace rather than being rebuilt here — see
 * LelangMarketplaceController for why that parsing stays in one language.
 */
import { readFile, writeFile } from 'node:fs/promises';
import { assertSafeCaption } from './fb-marketplace-caption.mjs';
import {
  REQUIRED_DESTINATION_COUNT,
  REQUIRED_GROUP_COUNT,
} from './fb-marketplace-group-accounting.mjs';
import {
  MINIMUM_LOTS_PER_ACCOUNT,
  REPOST_COOLDOWN_DAYS,
  planLelangSelection,
  releaseIneligibleIssueAssignments,
  releaseIneligibleAssignments,
} from './lelang-marketplace-selection.mjs';
import {
  DAILY_LELANG_MARKETPLACE_TITLE_PREFIX,
  findPreviousOpenLelangMarketplaceIssue,
  lelangMarketplaceIssueAssignments,
} from './lelang-marketplace-issue-guard.mjs';
import {
  formatLongRupiah,
  isScaledPrice,
  marketplaceFieldPrice,
} from './lelang-marketplace-listing.mjs';
import { accountLabel, assertUsableAccounts } from './lelang-marketplace-accounts.mjs';

const API_BASE = process.env.PROPERTY_API_BASE ?? __runtimeData.text("extension.javascript.JS_9dfd63628c63924e73fb31b2");
const LEDGER_PATH = process.env.LEDGER_PATH ?? '.github/data/fb-marketplace-lelang-ledger.json';
const ACCOUNTS_PATH = process.env.ACCOUNTS_PATH ?? '.github/data/fb-marketplace-lelang-accounts.json';
const REPOSITORY = process.env.GITHUB_REPOSITORY;
const GITHUB_TOKEN = process.env.GITHUB_TOKEN;
const DRY_RUN = process.env.DRY_RUN === '1';
const ISSUE_BODY_PATH = process.env.ISSUE_BODY_PATH;
const TODAY = process.env.TASK_DATE ?? witaDate();
// An unset workflow_dispatch input arrives as an empty string, and Number('') is
// 0 — which would silently reserve nothing at all.
const MINIMUM = positiveIntOr(process.env.MINIMUM_LOTS_PER_ACCOUNT, MINIMUM_LOTS_PER_ACCOUNT);
const PREFIX = DAILY_LELANG_MARKETPLACE_TITLE_PREFIX;

if (!REPOSITORY || (!GITHUB_TOKEN && !DRY_RUN)) {
  throw new Error('GITHUB_REPOSITORY and GITHUB_TOKEN are required.');
}

function positiveIntOr(value, fallback) {
  const parsed = Number.parseInt(String(value ?? '').trim(), 10);
  return Number.isInteger(parsed) && parsed > 0 ? parsed : fallback;
}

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
  const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus',
    'September', 'Oktober', 'November', 'Desember'];
  return `${weekdays[date.getUTCDay()]}, ${date.getUTCDate()} ${months[date.getUTCMonth()]} ${date.getUTCFullYear()}`;
}

async function readJson(path) {
  return JSON.parse(await readFile(path, 'utf8'));
}

async function readLedger() {
  try {
    const parsed = await readJson(LEDGER_PATH);
    return { version: 1, assignments: Array.isArray(parsed.assignments) ? parsed.assignments : [] };
  } catch (error) {
    if (error.code === 'ENOENT') return { version: 1, assignments: [] };
    throw error;
  }
}

async function readAccounts() {
  const parsed = await readJson(ACCOUNTS_PATH);

  return assertUsableAccounts(parsed.accounts ?? [], ACCOUNTS_PATH);
}

async function fetchJson(url, options = {}) {
  const response = await fetch(url, options);
  if (!response.ok) throw new Error(`Request failed (${response.status}) for ${url}`);
  return response.json();
}

/** Eligible lots with captions already carrying this account's WhatsApp number. */
let heldForReview = 0;
async function fetchLotsFor(account) {
  const url = `${API_BASE}/lelang/marketplace?whatsapp=${encodeURIComponent(account.whatsapp)}`;
  const payload = await fetchJson(url);
  heldForReview = Math.max(heldForReview, Number(payload.meta?.held_for_review ?? 0));
  const lots = payload.data ?? [];
  for (const lot of lots) assertSafeCaption(lot.caption, account.whatsapp);
  return lots;
}

async function github(path, options = {}) {
  return fetchJson(`https://api.github.com${path}`, {
    ...options,
    headers: {
      Accept: 'application/vnd.github+json',
      Authorization: `Bearer ${GITHUB_TOKEN}`,
      'X-GitHub-Api-Version': '2022-11-28',
      ...(options.headers ?? {}),
    },
  });
}

async function listDailyIssues() {
  if (DRY_RUN && process.env.DAILY_ISSUES_PATH) {
    const issues = await readJson(process.env.DAILY_ISSUES_PATH);
    return issues.filter((issue) => !issue.pull_request && issue.title?.startsWith(PREFIX));
  }
  const issues = await github(`/repos/${REPOSITORY}/issues?state=all&labels=fb-marketplace-lelang&per_page=100`);
  return issues.filter((issue) => !issue.pull_request && issue.title?.startsWith(PREFIX));
}

function marketplaceComposerChecklist() {
  return '- [ ] Alur Marketplace: pilih **Barang dijual** → kategori **Lain-lain** → kondisi **Baru**. Ini sama dengan implementasi posting properti reguler empat akun. **Jangan pilih Garden** dan jangan pakai formulir sewa.';
}

function lotBlock(lot, account, index) {
  const photoChecklist = lot.photos
    .map((url, photoIndex) => `    - [ ] Foto ${photoIndex + 1}: ${url}`)
    .join('\n');
  const fieldPrice = marketplaceFieldPrice(lot);
  const truePriceNote = isScaledPrice(lot)
    ? ` (nilai input Marketplace karena batas kolom; harga limit asli tetap **${formatLongRupiah(lot.harga_limit)}** di caption)`
    : '';
  const chain = lot.location_chain.length > 0 ? lot.location_chain.join(' → ') : 'Bali';

  return `#### ${index + 1}. ${lot.marketplace_title}

- [ ] Sumber operasional: [Lot #${lot.id}](${lot.admin_url}) — **jangan salin URL atau Lot ID ke caption**
- [ ] Tepat sebelum posting, buka sumber operasional dan pastikan **Posting Sosial Media = Diizinkan**. Periksa [izin posting lot saat ini](${API_BASE}/lelang/${lot.id}/posting-eligibility): wajib \`can_post: true\`. Bila false atau pemeriksaan gagal, jangan posting; minta admin memverifikasi. Ini juga wajib untuk tugas lama/repost dan tidak boleh dilewati dengan toggle atau caption lama.
- [ ] Lot resmi di lelang.go.id: ${lot.official_url ?? '(tidak tersedia)'} — untuk verifikasi harga dan batas penawaran saja
- [ ] Judul Marketplace: \`${lot.marketplace_title}\`
- [ ] Harga kolom Marketplace: **${formatLongRupiah(fieldPrice)}**${truePriceNote}
${marketplaceComposerChecklist()}
- [ ] Lokasi Marketplace: cari berurutan **${chain}**, lalu **Bali** bila semuanya gagal. Pilih hasil pertama yang masih berada dalam hierarki ini dan selalu tolak nama yang sama di luar Bali (contoh: Beng tidak boleh menjadi Bengaluru). Catat level yang dipakai.
- [ ] Upload **${lot.photos.length} foto autentik** berikut (maksimum 5), seluruhnya dari lot ini, urut seperti tertulis:
${photoChecklist}
- [ ] Salin caption kanonis berikut **persis**, tanpa URL, ID internal, nomor lain, atau teks tambahan:

\`\`\`text
${lot.caption}
\`\`\`

- [ ] Sebelum terbit: cocokkan seluruh ${lot.photos.length} thumbnail, lalu cocokkan judul, harga, lokasi, dan WA **${account.whatsapp}**.
- [ ] Setelah terbit: share ke **tepat ${REQUIRED_GROUP_COUNT} grup publik berbeda** properti/rumah/tanah/lelang yang relevan. Marketplace tidak dihitung sebagai grup.
- [ ] Buka **Penawaran Anda** dan verifikasi **${REQUIRED_DESTINATION_COUNT} tempat**: 1 Marketplace + ${REQUIRED_GROUP_COUNT} grup berbeda. **20 tempat berarti baru 19 grup dan belum selesai.**
- [ ] Catat URL Marketplace, status, waktu terbit, \`destination_count: ${REQUIRED_DESTINATION_COUNT}\`, \`group_share_count: ${REQUIRED_GROUP_COUNT}\`, waktu verifikasi, dan daftar tujuan grup pada ledger/komentar issue.`;
}

function accountSection(account, lots) {
  return `## Akun FB Marketplace: **${account.account}**

- Chrome profile: **${account.chromeProfile}**
- Facebook wajib: [${account.facebookName}](${account.facebookUrl})
- WhatsApp caption wajib: **${account.whatsapp}**
- Target hari ini: **${lots.length} lot lelang** (minimum ${MINIMUM}), masing-masing memakai **seluruh foto autentik yang tersedia (maksimum 5)** dan **tepat ${REQUIRED_GROUP_COUNT} grup publik berbeda** di luar Marketplace (**${REQUIRED_DESTINATION_COUNT} tempat total**)

${lots.map((lot, index) => lotBlock(lot, account, index)).join('\n\n')}`;
}

function issuePayload(lotsByAccount, accounts) {
  const total = [...lotsByAccount.values()].reduce((sum, lots) => sum + lots.length, 0);
  const assignees = [...new Set(accounts.map((account) => account.assignee))];

  const body = `Halo @${assignees.join(' @')},

Selesaikan seluruh task ini dalam satu run. Gunakan hanya reservasi di bawah dan identitas Facebook yang tepat. Caption sudah disusun oleh \`LelangCaptionBuilder\`; jangan menulis ulang secara bebas.

## Yang berbeda dari task properti biasa

- [ ] Ini **lot lelang negara**, bukan properti milik agensi. Jangan menjanjikan nego harga, dan jangan menyebut diri sebagai pemilik.
- [ ] **Harga limit bukan harga jual final.** Caption sudah menyebutnya "Harga limit"; jangan mengubah menjadi "harga jual".
- [ ] **Batas akhir penawaran di caption sengaja dua hari lebih awal** dari batas resmi, supaya pembeli punya waktu registrasi dan setor jaminan. Jangan "memperbaiki" tanggalnya memakai lelang.go.id.
- [ ] Jangan pernah menyebut **nilai jaminan**, nama/nomor penjual, nomor sertifikat, atau kode lot di listing.

## Kontrak kualitas wajib

- [ ] Verifikasi URL Facebook aktif sesuai akun sebelum read/write.\n- [ ] Semua lot, baik tanah maupun rumah, memakai composer **Barang dijual → Lain-lain → Baru**, sama dengan implementasi posting reguler empat akun. **Garden dilarang** dan tidak boleh dipakai sebagai fallback.
- [ ] Satu lot = seluruh foto autentik yang tersedia, maksimum 5, urut seperti tertulis. Bila sumber hanya memiliki 1–4 foto, gunakan semuanya dan lanjutkan.
- [ ] Caption harus sama dengan blok kanonis, memuat WA akun, dan **tidak boleh** memuat URL, Lot ID, API/GitHub/ledger, catatan internal, atau nomor telepon lain.
- [ ] Lokasi Facebook wajib berada di Bali dan dipilih dengan fallback hierarkis **desa/kelurahan → kecamatan → kabupaten/kota → Bali**; gunakan opsi paling spesifik yang tersedia dan jangan memilih hanya berdasarkan kemiripan nama.
- [ ] Lot lelang diposting **hanya** dari akun di bawah, bukan dari keempat akun properti. Lot lelang bukan stok agensi, dan mencampurnya membuat halaman properti mengiklankan barang yang tidak bisa dijualnya.
- [ ] Satu lot hanya diposting **sekali** pada tanggal WITA yang sama.
- [ ] Ikuti urutan Buffer tanpa pengecualian: habiskan lot **belum pernah diposting** menurut prioritas **Gianyar → Denpasar → Badung → wilayah lain**, lalu tenggat terdekat di dalam tiap wilayah. Repost baru boleh setelah seluruh stok eligible pernah diposting dan lot tersebut melewati cooldown **${REPOST_COOLDOWN_DAYS} hari**.
- [ ] Marketplace adalah tujuan terpisah. Setiap listing wajib memiliki **1 Marketplace + ${REQUIRED_GROUP_COUNT} grup unik = ${REQUIRED_DESTINATION_COUNT} tempat**; label **20 tempat** tidak memenuhi target.

${accounts.map((account) => accountSection(account, lotsByAccount.get(account.account) ?? [])).join('\n\n')}

## Penutupan task

- [ ] Tutup issue setelah seluruh **${total}/${total} listing** terverifikasi di Penawaran Anda dan masing-masing terbukti memiliki **${REQUIRED_DESTINATION_COUNT} tempat (1 Marketplace + ${REQUIRED_GROUP_COUNT} grup unik)**, termasuk yang masih sedang ditinjau.
- [ ] Bila sebuah lot ternyata sudah ditutup atau ditarik di lelang.go.id, batalkan listing-nya dan catat alasannya di komentar issue.

Issue ini dibuat otomatis oleh \`daily-lelang-marketplace-tasks.yml\`.`;

  return {
    title: `${PREFIX}, ${formatDateTitle()} — ${accountLabel(accounts)}`,
    body,
    assignees,
    labels: ['fb-marketplace-lelang', 'daily-task', 'AI task'],
  };
}

async function upsertIssue(existingIssue, lotsByAccount, accounts, reopen) {
  const payload = issuePayload(lotsByAccount, accounts);
  if (DRY_RUN) {
    if (ISSUE_BODY_PATH) await writeFile(ISSUE_BODY_PATH, `${payload.body}\n`);
    console.log(`DRY RUN: rendered ${payload.title}.`);
    return undefined;
  }
  if (existingIssue?.state === 'closed' && reopen) payload.state = 'open';
  const path = existingIssue
    ? `/repos/${REPOSITORY}/issues/${existingIssue.number}`
    : `/repos/${REPOSITORY}/issues`;
  const savedIssue = await github(path, {
    method: existingIssue ? 'PATCH' : 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  console.log(`${existingIssue ? 'Updated' : 'Created'} consolidated daily lelang Marketplace issue${existingIssue ? ` #${existingIssue.number}` : ''}.`);
  return savedIssue;
}

async function createInsufficientInventoryBlocker(count) {
  if (heldForReview > 0) {
    console.log(`Skipped blocker: ${heldForReview} lot(s) intentionally held for admin review; no publishing authorization.`);
    return;
  }
  const title = '[Blocker] Lot lelang eligible tidak cukup untuk FB Marketplace';
  if (DRY_RUN) {
    console.log(`DRY RUN blocker: ${title}; eligible=${count}.`);
    return;
  }
  const existing = await github(`/repos/${REPOSITORY}/issues?state=open&labels=fb-marketplace-lelang&per_page=100`);
  if (existing.some((issue) => !issue.pull_request && issue.title === title)) return;
  await github(`/repos/${REPOSITORY}/issues`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      title,
      labels: ['fb-marketplace-lelang', 'daily-task', 'AI task', 'blocker'],
      body: `Hanya ${count} lot lelang eligible tersedia pada ${TODAY}; dibutuhkan minimum ${MINIMUM} per akun. Jalankan \`lelang:fetch-and-push\` dari runner IP Indonesia, pastikan foto sudah termirror ke S3, lalu jalankan workflow kembali.`,
    }),
  });
}

const accounts = await readAccounts();
const ledger = await readLedger();

const dailyIssues = DRY_RUN && !process.env.DAILY_ISSUES_PATH ? [] : await listDailyIssues();
const title = `${PREFIX}, ${formatDateTitle()} — ${accountLabel(accounts)}`;
const existingIssue = dailyIssues.find((issue) => issue.title === title);
const previousOpenIssue = findPreviousOpenLelangMarketplaceIssue(dailyIssues, title);
const openDailyIssues = dailyIssues.filter((issue) => issue.state === 'open');
if (openDailyIssues.length > 1) {
  console.log(`Skipped ${title}; ${openDailyIssues.length} lelang Marketplace tasks are already open, so automatic reconciliation would be ambiguous.`);
  process.exit(0);
}
// An unfinished task owns the queue, but it must not pin expired/disabled lots
// forever. Reconcile that issue in place; never create a duplicate. If its
// body and ledger cannot be matched exactly, or any reservation is already
// marked published, stop without mutating anything for a human audit.
const issueToUpdate = existingIssue?.state === 'open'
  ? existingIssue
  : (previousOpenIssue ?? existingIssue);
let openIssueAssignments = [];
if (issueToUpdate?.state === 'open') {
  const match = lelangMarketplaceIssueAssignments(issueToUpdate, ledger.assignments, accounts);
  if (!match.complete || match.assignments.some((assignment) => assignment.status !== 'assigned')) {
    console.log(`Skipped ${title}; open lelang task #${issueToUpdate.number} cannot be safely reconciled (reservation/ledger mismatch or published work).`);
    process.exit(0);
  }
  openIssueAssignments = match.assignments;
}

// One request per account, because the caption embeds that account's number.
const lotsByAccountSource = new Map();
for (const account of accounts) {
  lotsByAccountSource.set(account.account, await fetchLotsFor(account));
}

const eligibleIds = new Set([...lotsByAccountSource.values()][0].map((lot) => Number(lot.id)));

// Reservations not yet posted are released when the lot stops being eligible —
// its deadline came too close, or it closed. Published history is never rewritten.
const reconciledToday = releaseIneligibleAssignments(ledger.assignments, TODAY, eligibleIds);
const reconciledIssue = openIssueAssignments.length > 0
  ? releaseIneligibleIssueAssignments(reconciledToday.assignments, openIssueAssignments, eligibleIds)
  : { assignments: reconciledToday.assignments, released: [] };
ledger.assignments = reconciledIssue.assignments;
const released = [...reconciledToday.released, ...reconciledIssue.released];
const releasedAssignments = released.length;
for (const assignment of released) {
  console.log(`Released unposted reservation ${assignment.account}/#${assignment.auction_id}: lot is no longer eligible.`);
}

const existingByAccount = new Map();
const historyByAccount = new Map();
const recentlyPostedByAccount = new Map();
for (const { account } of accounts) {
  existingByAccount.set(account, new Set(ledger.assignments
    .filter((assignment) => assignment.date === TODAY && assignment.account === account)
    .map((assignment) => Number(assignment.auction_id))));
  for (const assignment of openIssueAssignments) {
    if (assignment.account === account
      && assignment.status === 'assigned'
      && eligibleIds.has(Number(assignment.auction_id))) {
      existingByAccount.get(account).add(Number(assignment.auction_id));
    }
  }
  const published = ledger.assignments.filter((assignment) =>
    assignment.account === account && assignment.status === 'published'
  );
  historyByAccount.set(account, new Set(published
    .map((assignment) => Number(assignment.auction_id))));
  recentlyPostedByAccount.set(account, new Set(published
    .filter((assignment) => {
      const postedDate = String(assignment.date ?? '').slice(0, 10);
      const elapsedDays = (Date.parse(`${TODAY}T00:00:00Z`) - Date.parse(`${postedDate}T00:00:00Z`)) / __runtimeData.value("extension.javascript.JS_619d6a33617fad349ba0aa57");
      return Number.isFinite(elapsedDays) && elapsedDays >= 0 && elapsedDays < REPOST_COOLDOWN_DAYS;
    })
    .map((assignment) => Number(assignment.auction_id))));
}

const referenceLots = [...lotsByAccountSource.values()][0];
const selections = planLelangSelection({
  lots: referenceLots,
  accounts,
  date: TODAY,
  existingByAccount,
  historyByAccount,
  recentlyPostedByAccount,
  minimumCount: MINIMUM,
});

const assignedAt = new Date().toISOString();
let addedAssignments = 0;
const addedAssignmentRecords = [];
const lotsByAccount = new Map();

for (const account of accounts) {
  const chosen = selections.get(account.account) ?? [];
  for (const lot of chosen) {
    const assignment = {
      date: TODAY,
      issue_number: issueToUpdate?.number,
      account: account.account,
      assignee: account.assignee,
      auction_id: Number(lot.id),
      auction_slug: lot.slug,
      title: lot.marketplace_title,
      harga_limit: Number(lot.harga_limit),
      published_deadline: lot.published_deadline,
      location_chain: lot.location_chain,
      status: 'assigned',
      assigned_at: assignedAt,
      expected_photo_count: lot.photos.length,
    };
    ledger.assignments.push(assignment);
    addedAssignmentRecords.push(assignment);
    addedAssignments += 1;
  }

  // Render from this account's own payload, so every caption carries its number.
  const reserved = new Set([
    ...(existingByAccount.get(account.account) ?? []),
    ...chosen.map((lot) => Number(lot.id)),
  ]);
  // Rendered in the API's Buffer priority order, not the order they were
  // reserved, so a re-run cannot reshuffle the operator's working list.
  lotsByAccount.set(account.account, (lotsByAccountSource.get(account.account) ?? [])
    .filter((lot) => reserved.has(Number(lot.id))));
}

const shortfall = accounts.find((account) => (lotsByAccount.get(account.account) ?? []).length < MINIMUM);
if (shortfall) {
  await createInsufficientInventoryBlocker(referenceLots.length);
  // Do not leave a disabled/expired lot in a static issue merely because there
  // was no replacement inventory. A shorter honest task is safer than a stale
  // instruction that can still be posted manually.
  if (issueToUpdate && releasedAssignments > 0) {
    const savedIssue = await upsertIssue(issueToUpdate, lotsByAccount, accounts, false);
    for (const assignment of openIssueAssignments) {
      if (ledger.assignments.includes(assignment)) assignment.issue_number = savedIssue?.number ?? issueToUpdate.number;
    }
    for (const assignment of addedAssignmentRecords) assignment.issue_number = savedIssue?.number ?? issueToUpdate.number;
  }
  console.log(`Blocked: ${shortfall.account} has fewer than ${MINIMUM} eligible lots (inventory ${referenceLots.length}).`);
} else if (!issueToUpdate || addedAssignments > 0 || releasedAssignments > 0 || issueToUpdate.title !== title) {
  const savedIssue = await upsertIssue(issueToUpdate, lotsByAccount, accounts, addedAssignments > 0);
  for (const assignment of openIssueAssignments) {
    if (ledger.assignments.includes(assignment)) assignment.issue_number = savedIssue?.number ?? issueToUpdate.number;
  }
  for (const assignment of addedAssignmentRecords) assignment.issue_number = savedIssue?.number ?? issueToUpdate?.number;
} else {
  console.log(`No new reservations for ${TODAY}; the existing consolidated issue #${issueToUpdate.number} was left unchanged.`);
}

ledger.assignments = ledger.assignments.slice(-5000);
if (!DRY_RUN || process.env.WRITE_LEDGER_IN_DRY_RUN === '1') {
  await writeFile(LEDGER_PATH, `${JSON.stringify(ledger, null, 2)}\n`);
}
