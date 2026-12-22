#!/usr/bin/env node
import { readFile } from 'node:fs/promises';
import {
  CLEANUP_TITLE,
  cleanupIssueBody,
  expiredMarketplaceAssignments,
} from './lelang-marketplace-cleanup.mjs';

const repository = process.env.GITHUB_REPOSITORY;
const token = process.env.GITHUB_TOKEN;
const today = process.env.TASK_DATE ?? new Intl.DateTimeFormat('en-CA', {
  timeZone: 'Asia/Makassar', year: 'numeric', month: '2-digit', day: '2-digit',
}).format(new Date());

if (!repository || !token) throw new Error('GITHUB_REPOSITORY and GITHUB_TOKEN are required.');

const ledger = JSON.parse(await readFile(process.env.LEDGER_PATH ?? '.github/data/fb-marketplace-lelang-ledger.json', 'utf8'));
const accountConfig = JSON.parse(await readFile(process.env.ACCOUNTS_PATH ?? '.github/data/fb-marketplace-lelang-accounts.json', 'utf8'));
const account = accountConfig.accounts?.[0];
if (!account) throw new Error('No lelang Marketplace account is configured.');

const targets = expiredMarketplaceAssignments(ledger.assignments ?? [], today);
if (targets.length === 0) {
  console.log(`No expired Marketplace listing on ${today}.`);
  process.exit(0);
}

async function github(path, options = {}) {
  const response = await fetch(`https://api.github.com${path}`, {
    ...options,
    headers: {
      Accept: 'application/vnd.github+json',
      Authorization: `Bearer ${token}`,
      'X-GitHub-Api-Version': '2022-11-28',
      ...(options.headers ?? {}),
    },
  });
  if (!response.ok) throw new Error(`GitHub ${response.status}: ${await response.text()}`);
  return response.json();
}

const issues = await github(`/repos/${repository}/issues?state=open&labels=fb-marketplace-lelang-cleanup&per_page=100`);
const existing = issues.find((issue) => !issue.pull_request && issue.title === CLEANUP_TITLE);
const payload = {
  title: CLEANUP_TITLE,
  body: cleanupIssueBody(targets, account),
  labels: ['fb-marketplace-lelang-cleanup', 'AI task'],
  assignees: [account.assignee],
};

await github(existing ? `/repos/${repository}/issues/${existing.number}` : `/repos/${repository}/issues`, {
  method: existing ? 'PATCH' : 'POST',
  headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify(payload),
});
console.log(`${existing ? 'Updated' : 'Created'} cleanup issue with ${targets.length} target(s).`);
