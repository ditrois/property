#!/usr/bin/env node

import __runtimeData from "../../resources/runtime-data.cjs";
import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { resolve } from 'node:path';

export const TEAM = [
  { login: __runtimeData.text("extension.javascript.JS_cd98d9f57e0a8b18403bdc04"), name: 'Wayan Devi', account: 'Devi Property Bali' },
  { login: __runtimeData.text("extension.javascript.JS_98afe6eeb3d8066ed9dbe1e5"), name: 'Premananda', account: __runtimeData.text("extension.javascript.JS_95b2f929a1a618dfef89c5bb") },
  { login: __runtimeData.text("extension.javascript.JS_6e10afce002095356b6069de"), name: 'Made Ersani', account: __runtimeData.text("extension.javascript.JS_a74fab64019b55f3eb81ca4d") },
];

export const AUDIT_LABEL = 'autopost-weekly-audit';
export const INCIDENT_LABEL = 'autopost-incident';
export const AI_TASK_LABEL = 'AI task';
export const INCIDENT_ASSIGNEE = __runtimeData.text("extension.javascript.JS_7ae17177acb96d3ee4042e53");

const LABELS = [
  {
    name: 'weekly-task',
    color: 'BFD4F2',
    description: 'Recurring weekly task auto-created by GHA',
  },
  {
    name: AUDIT_LABEL,
    color: '1D76DB',
    description: 'Weekly review of property auto-posting across all social platforms',
  },
  {
    name: INCIDENT_LABEL,
    color: 'D93F0B',
    description: 'Problem found while reviewing property auto-posting',
  },
  {
    name: AI_TASK_LABEL,
    color: '7057FF',
    description: 'Task that can be completed by Codex',
  },
];

const PLATFORM_NAMES = [
  'TikTok',
  'Instagram Reels',
  'Threads',
  'X',
  'YouTube Shorts',
  'Facebook Page Reels',
  'Facebook Marketplace',
];

function witaDate(value) {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Makassar',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(value);
  const part = (type) => parts.find((candidate) => candidate.type === type)?.value;
  return `${part('year')}-${part('month')}-${part('day')}`;
}

export function weekRangeWita(value = new Date(), weekOffset = 0) {
  const date = new Date(`${witaDate(value)}T00:00:00Z`);
  const daysSinceMonday = (date.getUTCDay() + 6) % 7;
  date.setUTCDate(date.getUTCDate() - daysSinceMonday + (weekOffset * 7));
  const start = date.toISOString().slice(0, 10);
  date.setUTCDate(date.getUTCDate() + 6);
  return { start, end: date.toISOString().slice(0, 10) };
}

function checklist(items) {
  return items.map((item) => `- [ ] ${item}`).join('\n');
}

export function auditTitle(member, period) {
  return `Cek hasil auto-posting semua platform — ${member.account} — Minggu ${period.start}`;
}

export function auditBody(member, period) {
  return `Halo @${member.login},

Audit hasil auto-posting **${member.account}** untuk **${period.start} — ${period.end}**. Targetnya **5 posting per hari pada setiap platform** (35 posting per platform selama satu minggu).

## Checklist

${checklist([
    ...PLATFORM_NAMES.map((platform) => `${platform}: ada 5 posting setiap hari selama periode audit`),
    'Semua posting sudah diperiksa dan benar: properti, foto/video, caption, harga, lokasi, link, serta tidak ada posting salah atau duplikat',
    'Semua akun dan posting dapat dilihat tanpa login melalui mode incognito',
    'Nomor WhatsApp pada postingan dan bio/profile benar serta dapat dihubungi',
    'Semua posting memiliki views (tidak ada yang 0 views)',
  ])}

Tulis jumlah posting per platform dan sertakan link atau screenshot sebagai bukti di komentar.

## Jika menemukan kendala — wajib buat issue AI task

Untuk **setiap akar masalah berbeda**, kirim komentar baru pada issue ini yang diawali tepat dengan \`/kendala\`. Workflow akan otomatis membuat issue baru, assign ke @${INCIDENT_ASSIGNEE}, dan memberi label \`${AI_TASK_LABEL}\`.

Gunakan format singkat berikut:

\`\`\`
/kendala
Platform: TikTok / Instagram Reels / Threads / X / YouTube Shorts / Facebook Page Reels / Facebook Marketplace
Akun: ${member.account}
URL posting/akun:
Masalah:
Bukti:
\`\`\`

_Issue dibuat otomatis oleh workflow \`weekly-autopost-health-audit.yml\` untuk issue #897._`;
}

export function scheduledIssuePayload(member, period) {
  return {
    title: auditTitle(member, period),
    body: auditBody(member, period),
    assignees: [member.login],
    labels: ['weekly-task', AUDIT_LABEL],
  };
}

export function isProblemReport(body) {
  return /^\s*\/kendala(?:\s|$)/i.test(body ?? '');
}

export function incidentTitle(event) {
  return `[Auto Posting] Kendala audit #${event.issue.number} — komentar ${event.comment.id}`;
}

export function incidentBody(event) {
  const sourceMarker = `<!-- autopost-incident-source:${event.comment.id} -->`;
  const report = String(event.comment.body ?? '').slice(0, 20_000);
  return `${sourceMarker}
## Sumber laporan

- Issue audit: ${event.issue.html_url}
- Komentar kendala: ${event.comment.html_url}
- Pelapor: @${event.comment.user.login}

## Laporan asli

${report}

## Checklist triage

${checklist([
    'Baca issue audit dan komentar sumber secara lengkap',
    'Konfirmasi platform, akun, Property ID/URL, waktu WITA, dan jumlah dampak',
    'Pastikan laporan tidak memuat token, cookie, password, OTP, atau data sensitif',
    'Periksa riwayat scheduler/Buffer dan status posting eksternal',
    'Reproduksi masalah dengan data aman bila memungkinkan',
    'Tentukan apakah masalah berasal dari data properti, media, caption, scheduler, API, autentikasi, quota, atau platform',
    'Tentukan cakupan: satu posting, satu akun, satu platform, atau seluruh akun/platform',
    'Catat root cause atau blocker investigasi',
  ])}

## Checklist perbaikan

${checklist([
    'Buat perbaikan sekecil dan seaman mungkin',
    'Tambahkan atau perbarui test untuk root cause yang ditemukan',
    'Jalankan test terkait dan catat hasilnya',
    'Pastikan perbaikan tidak menduplikasi posting yang sudah terbit',
    'Pastikan perbaikan tidak membocorkan kredensial atau data pribadi',
    'Buat PR dan tunggu seluruh CI hijau',
    'Merge perbaikan setelah review dan CI hijau',
    'Verifikasi hasil di environment produksi',
    'Verifikasi posting baru/retry pada platform yang terdampak',
    'Tambahkan link PR, run, dan bukti verifikasi pada issue ini',
  ])}

## Checklist penutupan

${checklist([
    'Root cause terdokumentasi',
    'Perbaikan atau keputusan operasional terdokumentasi',
    'Tidak ada posting duplikat akibat proses recovery',
    'Platform dan akun terdampak kembali normal',
    'Issue audit sumber sudah menerima update dan link penyelesaian',
    'Issue ini hanya ditutup setelah verifikasi produksi selesai',
  ])}`;
}

export function incidentIssuePayload(event) {
  return {
    title: incidentTitle(event),
    body: incidentBody(event),
    assignees: [INCIDENT_ASSIGNEE],
    labels: [AI_TASK_LABEL, INCIDENT_LABEL],
  };
}

export function findPreviousOpenIncident(issues, currentTitle) {
  return issues.find((issue) => !issue.pull_request
    && issue.state === 'open'
    && issue.title !== currentTitle);
}

export function findPreviousOpenAudit(issues, member, currentTitle) {
  const accountMarker = `— ${member.account} —`;

  return issues.find((issue) => !issue.pull_request
    && issue.state === 'open'
    && issue.title !== currentTitle
    && issue.title.includes(accountMarker));
}

function repositoryParts(repository) {
  const [owner, repo, extra] = String(repository ?? '').split('/');
  if (!owner || !repo || extra) {
    throw new Error('GITHUB_REPOSITORY must use the owner/repo format.');
  }
  return { owner, repo };
}

async function githubRequest(repository, token, path, options = {}) {
  const response = await fetch(`https://api.github.com/repos/${repository}${path}`, {
    ...options,
    headers: {
      Accept: 'application/vnd.github+json',
      Authorization: `Bearer ${token}`,
      'Content-Type': 'application/json',
      'X-GitHub-Api-Version': '2022-11-28',
      ...(options.headers ?? {}),
    },
  });
  if (!response.ok) {
    const detail = await response.text();
    const error = new Error(`GitHub request failed (${response.status}) for ${path}: ${detail.slice(0, 500)}`);
    error.status = response.status;
    throw error;
  }
  if (response.status === 204) {
    return null;
  }
  return response.json();
}

async function ensureLabels(repository, token) {
  for (const label of LABELS) {
    try {
      await githubRequest(repository, token, '/labels', {
        method: 'POST',
        body: JSON.stringify(label),
      });
    } catch (error) {
      if (error.status !== 422) {
        throw error;
      }
    }
  }
}

async function createWeeklyAudits(repository, token) {
  await ensureLabels(repository, token);
  // The Monday run reviews the fully completed Monday-Sunday period, not the
  // new week that has only just started.
  const period = weekRangeWita(new Date(), -1);
  const existing = await githubRequest(
    repository,
    token,
    `/issues?state=all&labels=${encodeURIComponent(AUDIT_LABEL)}&sort=created&direction=desc&per_page=100`,
  );
  const existingTitles = new Set(existing.filter((issue) => !issue.pull_request).map((issue) => issue.title));

  for (const member of TEAM) {
    const payload = scheduledIssuePayload(member, period);
    if (existingTitles.has(payload.title)) {
      console.log(`Weekly audit already exists: ${payload.title}`);
      continue;
    }
    const previousOpen = findPreviousOpenAudit(existing, member, payload.title);
    if (previousOpen) {
      console.log(`Skipped weekly audit for ${member.account}; previous audit #${previousOpen.number} is still open: ${previousOpen.title}`);
      continue;
    }
    const issue = await githubRequest(repository, token, '/issues', {
      method: 'POST',
      body: JSON.stringify(payload),
    });
    console.log(`Created weekly audit #${issue.number} for ${member.login}.`);
  }
}

async function createIncident(repository, token, event) {
  if (!isProblemReport(event.comment?.body)) {
    console.log('Comment does not start with /kendala; nothing to do.');
    return;
  }
  const labels = (event.issue?.labels ?? []).map((label) => typeof label === 'string' ? label : label.name);
  if (!labels.includes(AUDIT_LABEL)) {
    console.log(`Source issue does not have the ${AUDIT_LABEL} label; nothing to do.`);
    return;
  }

  await ensureLabels(repository, token);
  const payload = incidentIssuePayload(event);
  const existing = await githubRequest(
    repository,
    token,
    `/issues?state=all&labels=${encodeURIComponent(INCIDENT_LABEL)}&sort=created&direction=desc&per_page=100`,
  );
  const duplicate = existing.find((issue) => !issue.pull_request && issue.title === payload.title);
  if (duplicate) {
    console.log(`Incident already exists: #${duplicate.number}.`);
    return;
  }
  const previousOpen = findPreviousOpenIncident(existing, payload.title);
  if (previousOpen) {
    console.log(`Skipped incident; previous auto-posting incident #${previousOpen.number} is still open: ${previousOpen.title}`);
    return;
  }

  const incident = await githubRequest(repository, token, '/issues', {
    method: 'POST',
    body: JSON.stringify(payload),
  });
  await githubRequest(repository, token, `/issues/${event.issue.number}/comments`, {
    method: 'POST',
    body: JSON.stringify({ body: `Issue kendala dibuat otomatis: #${incident.number}` }),
  });
  console.log(`Created incident #${incident.number} from comment ${event.comment.id}.`);
}

export async function main(env = process.env) {
  const repository = env.GITHUB_REPOSITORY;
  const token = env.GITHUB_TOKEN;
  repositoryParts(repository);
  if (!token) {
    throw new Error('GITHUB_TOKEN is required.');
  }

  if (env.GITHUB_EVENT_NAME === 'schedule' || env.GITHUB_EVENT_NAME === 'workflow_dispatch') {
    await createWeeklyAudits(repository, token);
    return;
  }
  if (env.GITHUB_EVENT_NAME === 'issue_comment') {
    if (!env.GITHUB_EVENT_PATH) {
      throw new Error('GITHUB_EVENT_PATH is required for issue_comment events.');
    }
    const event = JSON.parse(await readFile(env.GITHUB_EVENT_PATH, 'utf8'));
    await createIncident(repository, token, event);
    return;
  }
  throw new Error(`Unsupported event: ${env.GITHUB_EVENT_NAME}`);
}

const invokedPath = process.argv[1] ? resolve(process.argv[1]) : '';
if (invokedPath && invokedPath === fileURLToPath(import.meta.url)) {
  await main();
}
