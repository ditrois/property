#!/usr/bin/env node

import __runtimeData from "../../resources/runtime-data.cjs";
import { readFile, writeFile } from 'node:fs/promises';

const CONFIG_PATH = process.env.CONFIG_PATH ?? '.github/data/fb-group-property-search.json';
const ACCOUNTS_PATH = process.env.ACCOUNTS_PATH ?? '.github/data/fb-marketplace-accounts.json';
const LEDGER_PATH = process.env.LEDGER_PATH ?? '.github/data/fb-group-property-search-ledger.json';
const REPOSITORY = process.env.GITHUB_REPOSITORY;
const GITHUB_TOKEN = process.env.GITHUB_TOKEN;
const DRY_RUN = process.env.DRY_RUN === '1';
const ISSUE_BODY_PATH = process.env.ISSUE_BODY_PATH;
const TASK_DATE = process.env.TASK_DATE ?? witaDate();
const DAILY_TITLE_PREFIX = '[FB Group Search] Pencarian properti — ';

export function witaDate(now = new Date()) {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Makassar', year: 'numeric', month: '2-digit', day: '2-digit',
  }).formatToParts(now);
  const get = (type) => parts.find((part) => part.type === type)?.value;
  return `${get('year')}-${get('month')}-${get('day')}`;
}

function subtractDays(date, days) {
  const value = new Date(`${date}T00:00:00Z`);
  value.setUTCDate(value.getUTCDate() - days);
  return value.toISOString().slice(0, 10);
}

function decimalId(value) {
  return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 }).format(Number(value));
}

function hashSeed(text) {
  let hash = __runtimeData.value("extension.javascript.JS_6a588696ca26facaa83703a2");
  for (const character of text) {
    hash ^= character.codePointAt(0);
    hash = Math.imul(hash, __runtimeData.value("extension.javascript.JS_87b030223957be9fa8be86cc"));
  }
  return hash >>> 0;
}

function seededRandom(seed) {
  let state = seed >>> 0;
  return () => {
    state += __runtimeData.value("extension.javascript.JS_c449880413d3eabdc5266fd2");
    let value = state;
    value = Math.imul(value ^ (value >>> 15), value | 1);
    value ^= value + Math.imul(value ^ (value >>> 7), value | 61);
    return ((value ^ (value >>> 14)) >>> 0) / __runtimeData.value("extension.javascript.JS_6c1ca4002509bc24e93aa421");
  };
}

function shuffled(values, seed) {
  const output = [...values];
  const random = seededRandom(seed);
  for (let index = output.length - 1; index > 0; index -= 1) {
    const other = Math.floor(random() * (index + 1));
    [output[index], output[other]] = [output[other], output[index]];
  }
  return output;
}

export function validateSetup(config, accounts) {
  if (config.version !== 2 || config.timezone !== 'Asia/Makassar') throw new Error('Unsupported group-search configuration.');
  if (!config.trial || config.trial.minimum_days < 7) throw new Error('Trial must run for at least seven days.');
  if (!/^\d{4}-\d{2}-\d{2}$/.test(config.trial.starts_on ?? '')) throw new Error('Trial start date must use YYYY-MM-DD.');
  if (config.trial.max_profile_posts_per_account_per_day !== 1) throw new Error('The controlled profile-first flow must create one post per account per day.');
  if (config.trial.dedupe_window_days < 7) throw new Error('Deduplication window must be at least seven days.');
  if (config.trial.share_group_count !== 20 || config.group_selection?.required_count !== 20) throw new Error('Every profile post must be shared to exactly 20 groups.');
  if (!Array.isArray(config.accounts) || config.accounts.length !== 4) throw new Error('Exactly four account plans are required.');
  if (!Array.isArray(accounts) || accounts.length !== 4) throw new Error('Exactly four Facebook account identities are required.');

  const villages = config.search_pool?.villages ?? [];
  if (villages.length !== 70) throw new Error('The Gianyar pool must contain exactly 70 villages/kelurahan.');
  if (new Set(villages.map((item) => `${item.village}|${item.district}`)).size !== 70) throw new Error('Village entries must be unique.');
  const expectedDistricts = new Set(['Sukawati', 'Blahbatuh', 'Gianyar', 'Tampaksiring', 'Ubud', 'Tegallalang', 'Payangan']);
  const actualDistricts = new Set(villages.map((item) => item.district));
  if (actualDistricts.size !== expectedDistricts.size || [...expectedDistricts].some((district) => !actualDistricts.has(district))) {
    throw new Error('Village pool must cover all seven Gianyar districts.');
  }
  const sizes = config.search_pool?.property_types?.tanah?.sizes_are ?? [];
  const floors = config.search_pool?.property_types?.rumah?.floors ?? [];
  if (JSON.stringify(sizes) !== JSON.stringify([1, 1.5, 2])) throw new Error('Land sizes must be 1, 1.5, and 2 are.');
  if (JSON.stringify(floors) !== JSON.stringify([1, 2])) throw new Error('House floors must be 1 and 2.');

  const identities = new Map(accounts.map((account) => [account.account, account]));
  for (const plan of config.accounts) {
    const identity = identities.get(plan.account);
    if (!identity?.chromeProfile || !identity?.facebookUrl || !identity?.whatsapp) throw new Error(`Incomplete identity for ${plan.account}.`);
    if (!/^\d{2}:\d{2}$/.test(plan.posting_time ?? '')) throw new Error(`Invalid posting time for ${plan.account}.`);
  }
  return config.search_pool;
}

export function buildCandidatePool(config) {
  const candidates = [];
  for (const location of config.search_pool.villages) {
    for (const size of config.search_pool.property_types.tanah.sizes_are) {
      candidates.push({
        combination_key: `tanah|${location.village}|${location.district}|${size}`,
        property_type: 'tanah', location, land_size_are: size, floors: null,
      });
    }
    for (const floors of config.search_pool.property_types.rumah.floors) {
      candidates.push({
        combination_key: `rumah|${location.village}|${location.district}|${floors}`,
        property_type: 'rumah', location, land_size_are: null, floors,
      });
    }
  }
  return candidates;
}

export function findPreviousOpenIssue(issues, currentTitle) {
  return issues.find((issue) => !issue.pull_request
    && issue.state === 'open'
    && issue.title.startsWith(DAILY_TITLE_PREFIX)
    && issue.title !== currentTitle);
}

export function buildPost(candidate, identity) {
  const district = candidate.location.district === 'Tegallalang' ? 'Tegalalang' : candidate.location.district;
  const place = [...new Set([candidate.location.village, district, 'Gianyar'])].join(', ');
  const need = candidate.property_type === 'tanah'
    ? `Tanah ukuran ${decimalId(candidate.land_size_are)} Are`
    : `Rumah ${candidate.floors} Lantai`;
  return {
    title: `Dicari ${need} di ${candidate.location.village}`,
    body: `Dicari ${need} di ${place}. Hubungi WA ${identity.whatsapp}`,
  };
}

export function planPosts({ config, accounts, ledger, date = TASK_DATE }) {
  validateSetup(config, accounts);
  if (date < config.trial.starts_on) return [];
  const cutoff = subtractDays(date, config.trial.dedupe_window_days);
  const recentKeys = new Set((ledger.posts ?? [])
    .filter((post) => post.date >= cutoff && post.date < date && post.status !== 'failed')
    .map((post) => post.combination_key));
  const sameDayAccounts = new Set((ledger.posts ?? [])
    .filter((post) => post.date === date && post.status !== 'failed')
    .map((post) => post.account));
  const candidates = shuffled(
    buildCandidatePool(config).filter((candidate) => !recentKeys.has(candidate.combination_key)),
    hashSeed(`${date}|gianyar-profile-search-v2`),
  );
  const identities = new Map(accounts.map((account) => [account.account, account]));
  const posts = [];
  for (const [index, plan] of config.accounts.entries()) {
    if (sameDayAccounts.has(plan.account)) continue;
    const candidate = candidates.shift();
    if (!candidate) throw new Error('No unused Gianyar search combinations remain inside the dedupe window.');
    const identity = identities.get(plan.account);
    posts.push({
      date,
      account: plan.account,
      chrome_profile: identity.chromeProfile,
      facebook_name: identity.facebookName,
      facebook_url: identity.facebookUrl,
      whatsapp: identity.whatsapp,
      scheduled_time: plan.posting_time,
      combination_key: candidate.combination_key,
      candidate,
      content: buildPost(candidate, identity),
      required_group_share_count: config.trial.share_group_count,
    });
  }
  return posts;
}

export function renderIssue(config, accounts, posts, date = TASK_DATE) {
  validateSetup(config, accounts);
  const sections = posts.length ? posts.map((post, index) => `## ${index + 1}. ${post.account}

- Chrome: **${post.chrome_profile}**
- Facebook: [${post.facebook_name}](${post.facebook_url})
- Jadwal WITA: **${post.scheduled_time}**
- Kombinasi unik: \`${post.combination_key}\`
- WhatsApp wajib: **${post.whatsapp}**

### Caption profil

\`\`\`text
${post.content.body}
\`\`\`

### Eksekusi

- [ ] Verifikasi profil Facebook aktif sama dengan URL di atas
- [ ] Pastikan kombinasi tidak pernah diposting dalam ${config.trial.dedupe_window_days} hari terakhir
- [ ] Terbitkan caption di **profil sendiri terlebih dahulu** dengan audiens Public; jangan membuat posting awal langsung di grup
- [ ] Verifikasi caption berisi tepat \`Hubungi WA ${post.whatsapp}\` dan tidak berisi nomor akun lain
- [ ] Catat URL posting profil
- [ ] Dari posting profil tersebut, share ke tepat **${post.required_group_share_count} grup** publik, aktif, relevan, dan sudah joined
- [ ] Jangan hitung profil sebagai grup; verifikasi 20 nama/URL grup yang berbeda
- [ ] Catat status setiap share: published, pending approval, rejected, atau failed
- [ ] Simpan URL posting profil, 20 tujuan grup, timestamp, dan respons ke ledger melalui PR`).join('\n\n') : 'Belum ada posting: trial belum dimulai atau seluruh akun sudah memiliki reservation hari ini.';

  return `## Tujuan

Jalankan pencarian properti acak dari seluruh 70 desa/kelurahan Kabupaten Gianyar. Pilihan kebutuhan hanya:

- Tanah: 1 are, 1,5 are, atau 2 are
- Rumah: 1 lantai atau 2 lantai

Kombinasi jenis + desa + ukuran/lantai tidak boleh berulang secara global selama minimal ${config.trial.dedupe_window_days} hari.

## Alur wajib

1. Posting ke profil Facebook akun yang benar.
2. Setelah URL profil tersedia, share posting profil yang sama ke tepat 20 grup terkait.
3. Jangan membuat posting sumber langsung di grup.

## QC global

- [ ] Fakta desa, kecamatan, jenis, ukuran/lantai tidak diubah
- [ ] Setiap caption memakai hanya WhatsApp akun terkait dalam format \`Hubungi WA ...\`
- [ ] Semua 20 grup publik, relevan, aktif, sudah joined, dan berbeda
- [ ] CAPTCHA, challenge, restriction, rate limit, dan approval tidak dilewati
- [ ] Respons dan lead dicatat tanpa mengarang data atau menjanjikan transaksi

${sections}

## Penutupan

- [ ] Tutup issue harian hanya setelah seluruh posting profil dan 20 share per posting tercatat, atau alasan skip yang valid terdokumentasi
- [ ] Setup #832 tetap terbuka sampai laporan uji minimal ${config.trial.minimum_days} hari selesai

<!-- fb-group-search-plan:${date}:v2 -->
Dibuat otomatis oleh \`daily-fb-group-property-search.yml\` untuk ${date}.`;
}

async function readJson(path) {
  return JSON.parse(await readFile(path, 'utf8'));
}

async function github(path, options = {}) {
  const response = await fetch(`https://api.github.com${path}`, {
    ...options,
    headers: {
      Accept: 'application/vnd.github+json', Authorization: `Bearer ${GITHUB_TOKEN}`,
      'X-GitHub-Api-Version': '2022-11-28', ...(options.headers ?? {}),
    },
  });
  const text = await response.text();
  if (!response.ok) throw new Error(`GitHub ${response.status}: ${text}`);
  return text ? JSON.parse(text) : null;
}

async function ensureLabel(name, color, description) {
  try {
    await github(`/repos/${REPOSITORY}/labels`, {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ name, color, description }),
    });
  } catch (error) {
    if (!String(error.message).includes('422')) throw error;
  }
}

async function main() {
  const [config, accountData, ledger] = await Promise.all([
    readJson(CONFIG_PATH), readJson(ACCOUNTS_PATH), readJson(LEDGER_PATH),
  ]);
  const accounts = accountData.accounts ?? [];
  const posts = planPosts({ config, accounts, ledger, date: TASK_DATE });
  const body = renderIssue(config, accounts, posts, TASK_DATE);
  const title = `${DAILY_TITLE_PREFIX}${TASK_DATE}`;
  if (DRY_RUN) {
    if (ISSUE_BODY_PATH) await writeFile(ISSUE_BODY_PATH, `${body}\n`);
    console.log(`DRY RUN: ${title}; ${posts.length} profile post(s), ${posts.length * config.trial.share_group_count} group share(s) planned.`);
    return;
  }
  if (!REPOSITORY || !GITHUB_TOKEN) throw new Error('GITHUB_REPOSITORY and GITHUB_TOKEN are required.');
  await ensureLabel('fb-group-search', '0E8A16', 'Facebook profile-first property-search automation');
  await ensureLabel('AI task', '7057FF', 'Task that can be completed by Codex');
  const existing = await github(`/repos/${REPOSITORY}/issues?state=all&labels=fb-group-search&per_page=100`);
  const issue = existing.find((item) => !item.pull_request && item.title === title);
  const labels = ['fb-group-search', 'AI task'];
  if (issue) {
    await github(`/repos/${REPOSITORY}/issues/${issue.number}`, {
      method: 'PATCH', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ assignees: [__runtimeData.text("extension.javascript.JS_7ae17177acb96d3ee4042e53")], labels }),
    });
    console.log(`Preserved existing ${title}; daily assignments are immutable after first creation.`);
    return;
  }
  const previousOpenIssue = findPreviousOpenIssue(existing, title);
  if (previousOpenIssue) {
    console.log(`Skipped ${title}; previous task #${previousOpenIssue.number} is still open: ${previousOpenIssue.title}`);
    return;
  }
  await github(`/repos/${REPOSITORY}/issues`, {
    method: 'POST', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ title, body, assignees: [__runtimeData.text("extension.javascript.JS_7ae17177acb96d3ee4042e53")], labels }),
  });
  console.log(`Created ${title}; ${posts.length} profile post(s), ${posts.length * config.trial.share_group_count} group share(s) planned.`);
}

if (process.argv[1] && import.meta.url === new URL(`file://${process.argv[1]}`).href) await main();
