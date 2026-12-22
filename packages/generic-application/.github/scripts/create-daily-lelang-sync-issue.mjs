#!/usr/bin/env node

import __runtimeData from "../../resources/runtime-data.cjs";
import { pathToFileURL } from 'node:url';

export const TITLE_PREFIX = '[Daily Lelang Sync]';

export function witaDate(now = new Date()) {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Makassar',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(now);
  const get = (type) => parts.find((part) => part.type === type)?.value;
  return `${get('year')}-${get('month')}-${get('day')}`;
}

export function issuePayload(date = witaDate()) {
  return {
    title: `${TITLE_PREFIX} ${date}`,
    labels: ['AI task'],
    assignees: [__runtimeData.text("extension.javascript.JS_7ae17177acb96d3ee4042e53")],
    body: `${__runtimeData.text("extension.javascript.JS_163d17a3772564c378085063")}`,
  };
}

export function previousOpenIssue(issues) {
  return issues.find((issue) => !issue.pull_request && issue.state === 'open' && issue.title?.startsWith(TITLE_PREFIX)) ?? null;
}

async function github(path, token, options = {}) {
  const response = await fetch(`https://api.github.com${path}`, {
    ...options,
    headers: {
      Accept: 'application/vnd.github+json',
      Authorization: `Bearer ${token}`,
      'X-GitHub-Api-Version': '2022-11-28',
      ...(options.headers ?? {}),
    },
  });
  if (!response.ok) throw new Error(`GitHub request failed (${response.status}) for ${path}`);
  return response.json();
}

async function listOpenIssues(repository, token) {
  const result = [];
  for (let page = 1; ; page += 1) {
    const issues = await github(
      `/repos/${repository}/issues?state=open&per_page=100&page=${page}`,
      token,
    );
    result.push(...issues);
    if (issues.length < 100) return result;
  }
}

export async function main(env = process.env) {
  const repository = env.GITHUB_REPOSITORY;
  const token = env.GITHUB_TOKEN;
  if (!repository || !token) throw new Error('GITHUB_REPOSITORY and GITHUB_TOKEN are required.');

  const issues = await listOpenIssues(repository, token);
  const previous = previousOpenIssue(issues);
  if (previous) {
    console.log(`Skipped: previous lelang sync issue #${previous.number} is still open.`);
    return;
  }

  const payload = issuePayload(env.TASK_DATE || witaDate());
  await github(`/repos/${repository}/issues`, token, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  console.log(`Created ${payload.title}.`);
}

const invokedAsScript = process.argv[1]
  && import.meta.url === pathToFileURL(process.argv[1]).href;

if (invokedAsScript) {
  main().catch((error) => {
    console.error(error);
    process.exitCode = 1;
  });
}
