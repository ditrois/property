#!/usr/bin/env node

import __runtimeData from "../../resources/runtime-data.cjs";
/**
 * Open one weekly Facebook Marketplace audit issue for all configured accounts.
 * It is idempotent for its WITA week and is completed by the local AI-task
 * scheduler using the Facebook Marketplace skill.
 */
const REPOSITORY = process.env.GITHUB_REPOSITORY;
const GITHUB_TOKEN = process.env.GITHUB_TOKEN;
const PREFIX = 'Audit mingguan listing FB Marketplace';
const ACCOUNTS = [
  __runtimeData.text("extension.javascript.JS_6e10afce002095356b6069de"),
  __runtimeData.text("extension.javascript.JS_98afe6eeb3d8066ed9dbe1e5"),
  'Devi Property Bali',
];
const ASSIGNEE = __runtimeData.text("extension.javascript.JS_7ae17177acb96d3ee4042e53");

if (!REPOSITORY || !GITHUB_TOKEN) {
  throw new Error('GITHUB_REPOSITORY and GITHUB_TOKEN are required.');
}

function witaDate() {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Makassar',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(new Date());
  const get = (type) => parts.find((part) => part.type === type)?.value;
  return `${get('year')}-${get('month')}-${get('day')}`;
}

function weekStart() {
  const date = new Date(`${witaDate()}T00:00:00Z`);
  const daysSinceMonday = (date.getUTCDay() + 6) % 7;
  date.setUTCDate(date.getUTCDate() - daysSinceMonday);
  return date.toISOString().slice(0, 10);
}

async function request(path, options = {}) {
  const response = await fetch(`https://api.github.com${path}`, {
    ...options,
    headers: {
      Accept: 'application/vnd.github+json',
      Authorization: `Bearer ${GITHUB_TOKEN}`,
      'X-GitHub-Api-Version': '2022-11-28',
      ...(options.headers ?? {}),
    },
  });
  if (!response.ok) {
    throw new Error(`GitHub request failed (${response.status}) for ${path}`);
  }
  return response.json();
}

function accountSection(account) {
  return `### Akun FB Marketplace: **${account}**

- [ ] Buka profile Chrome/Facebook yang benar untuk akun ini dan buka daftar listing Marketplace aktif.
- [ ] Inventaris seluruh listing aktif (jangan hanya cek listing dari task harian).
- [ ] Untuk setiap listing, cocokkan ke properti Ditrois memakai URL, Property ID, atau judul yang tervalidasi.
- [ ] Periksa **status sumber kanonis** pada record properti Ditrois. Nilai \`status\` / \`availability\` record (mis. \`Published\` / \`InStock\`) adalah satu-satunya penentu.
- [ ] Jangan pernah memakai HTTP endpoint, termasuk \`404\` dari \`/api/v1/properties/<id>\`, sebagai sinyal status. Halaman slug dan daftar pencarian hanya untuk mencocokkan identitas record, bukan untuk mengalahkan nilai status kanonis.
- [ ] Pilih tindakan Facebook Marketplace **Mark as sold** hanya bila record kanonis secara eksplisit menyatakan status bukan Published/InStock (sold, cancelled, draft, atau unavailable). Jangan hapus listing dan jangan membuat listing baru.
- [ ] Verifikasi listing yang ditandai sold tidak lagi aktif/ditampilkan kepada buyer.
- [ ] Biarkan listing yang status sumbernya masih Published tetap aktif tanpa perubahan.
- [ ] Tambahkan ringkasan hasil akun ini pada issue: jumlah diperiksa, tetap aktif, ditandai sold, dan listing yang tidak dapat dicocokkan.`;
}

function body(monday) {
  return `Halo @${ASSIGNEE},

Audit seluruh listing **aktif** Facebook Marketplace untuk seluruh akun berikut pada minggu yang dimulai ${monday}. Selesaikan setiap bagian; setiap bagian adalah akun yang berbeda.

${ACCOUNTS.map(accountSection).join('\n\n')}

## Penutupan task
- [ ] Tutup issue hanya setelah seluruh listing aktif dari semua akun sudah diaudit atau blocker akses/pencocokan yang spesifik sudah didokumentasikan.

Aturan penting: jangan menandai sold hanya karena tidak bisa mencocokkan judul. Catat sebagai blocker dan minta tindakan manusia bila identitas listing tidak dapat diverifikasi.

Issue ini dibuat otomatis oleh \`weekly-fb-marketplace-audit-tasks.yml\`.`;
}

const monday = weekStart();
const title = `${PREFIX} — Minggu ${monday} — Semua akun`;
const openIssues = await request(
  `/repos/${REPOSITORY}/issues?state=open&labels=weekly-audit&per_page=100`,
);
const existing = openIssues.find((issue) => !issue.pull_request && issue.title === title);
const previousOpen = openIssues.find((issue) => !issue.pull_request
  && issue.title?.startsWith(`${PREFIX} — Minggu`)
  && issue.title !== title);
const payload = {
  title,
  body: body(monday),
  assignees: [ASSIGNEE],
  labels: ['fb-marketplace', 'weekly-audit', 'AI task'],
};

if (existing) {
  await request(`/repos/${REPOSITORY}/issues/${existing.number}`, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  console.log(`Updated consolidated weekly audit issue #${existing.number}.`);
} else if (previousOpen) {
  console.log(`Skipped ${title}; previous weekly audit #${previousOpen.number} is still open: ${previousOpen.title}`);
} else {
  await request(`/repos/${REPOSITORY}/issues`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  console.log('Created one consolidated weekly Marketplace audit issue for all accounts.');
}
