#!/usr/bin/env node
import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { resolve } from 'node:path';

const ACCOUNTS_PATH = process.env.ACCOUNTS_PATH;
const TASKS_PATH = process.env.TASKS_PATH ?? 'resources/recurring-issues/products.json';
const TEMPLATE_PATH = process.env.TEMPLATE_PATH;
const TASK_ID = 'property.weekly-fb-marketplace-other-products';
const REQUIRED_ACCOUNT_FIELDS = ['account', 'assignee', 'chromeProfile', 'facebookName', 'facebookUrl', 'whatsapp'];

export function validateAccounts(accounts, accountNames) {
  if (!Array.isArray(accounts) || !Array.isArray(accountNames) || accountNames.length === 0
    || accountNames.some((name) => typeof name !== 'string' || name.trim() === '')
    || new Set(accountNames).size !== accountNames.length) {
    throw new Error('A unique, non-empty Marketplace account scope is required.');
  }

  const selected = accountNames.map((name) => accounts.find((account) => account.account === name));
  if (selected.some((account) => !account)) {
    throw new Error('Marketplace account scope references an unknown identity.');
  }
  if (selected.some((account) => REQUIRED_ACCOUNT_FIELDS.some((field) => !account[field]))) {
    throw new Error('Every scoped Marketplace account must have a complete mapping.');
  }

  return selected;
}

function patokCaption(whatsapp) {
  return [
    'Jual Patok Tanah BPN 🪧',
    'Patok batas tanah standar BPN — kuat, tahan lama, dan menandai batas lahan Anda dengan jelas. Cocok untuk kavling, kebun, dan tanah pribadi.',
    '✅ Harga hanya Rp30.000 per patok',
    '✅ Kualitas sesuai standar BPN',
    '✅ Bisa pesan banyak untuk patok keliling lahan',
    '📍 Area Gianyar, Bali dan sekitarnya',
    'Pesan sekarang sebelum batas tanah Anda jadi masalah.',
    `WA ${whatsapp}`,
  ].join('\n\n');
}

function accountSection(account) {
  return `## Akun FB Marketplace: **${account.account}**

- Chrome profile: **${account.chromeProfile}**
- Facebook wajib: [${account.facebookName}](${account.facebookUrl})
- WhatsApp caption wajib: **${account.whatsapp}**
- [ ] Verifikasi profil Chrome dan nama seller Facebook di UI sebelum mulai; jika tidak cocok, catat blocker tanpa menebak.
- [ ] Periksa Tawaran Anda untuk produk yang sama pada tanggal WITA ini. Jika sudah ada, catat URL/status dan anggap selesai tanpa memposting ulang.
- [ ] Salin caption di bawah persis; jangan tambahkan URL, ID internal, catatan operasional, atau nomor telepon lain.

\`\`\`text
${patokCaption(account.whatsapp)}
\`\`\`

- [ ] Lampirkan tepat IMG_5816.jpg, IMG_5817.jpg, IMG_5818.jpg, dan IMG_5819.jpg dari \`public/products/patok\`; urutan boleh diacak. Jangan gunakan video atau media lain.
- [ ] Isi detail sesuai payload global; pilih Marketplace saja dan pastikan semua grup tidak dicentang.
- [ ] Jika Facebook secara eksplisit menandai duplikat, cocokkan tawaran lama, catat URL/status, jangan klik “Perbarui foto”, dan anggap selesai tanpa mengubah listing lama.
- [ ] Setelah submit atau crash, baca ulang Tawaran Anda sebelum retry. Jika listing baru ada, catat URL/status; jika tidak ada dan tidak ada peringatan duplikat, lakukan paling banyak satu retry aman.
- [ ] Catat hasil akun: posted/under review, same-day listing, duplicate, atau blocker; URL; tanggal WITA; 4 foto; dan tujuan Marketplace.`;
}

export function renderIssue(accounts, accountNames, template) {
  const selected = validateAccounts(accounts, accountNames);
  if (typeof template !== 'string' || template.trim() === '') {
    throw new Error('The weekly other-products issue template is required.');
  }

  const body = template
    .replaceAll('{{account_sections}}', selected.map(accountSection).join('\n\n'))
    .replaceAll('{{account_count}}', String(selected.length));
  if (/\{\{[^}]+\}\}/.test(body)) {
    throw new Error('Unresolved weekly other-products issue placeholder.');
  }

  return body;
}

async function main() {
  const { tasks = [] } = JSON.parse(await readFile(TASKS_PATH, 'utf8'));
  const task = tasks.find(({ id }) => id === TASK_ID);
  if (!task?.account_names || !task.accounts || !task.body_template) {
    throw new Error(`Missing account scope, mapping, or template for ${TASK_ID}.`);
  }
  const [{ accounts = [] }, template] = await Promise.all([
    readFile(ACCOUNTS_PATH ?? task.accounts, 'utf8').then(JSON.parse),
    readFile(TEMPLATE_PATH ?? task.body_template, 'utf8'),
  ]);
  console.log(renderIssue(accounts, task.account_names, template));
}

if (process.argv[1] && fileURLToPath(import.meta.url) === resolve(process.argv[1])) await main();
