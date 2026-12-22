import {execFileSync} from 'node:child_process';
import {createHash} from 'node:crypto';
import {readFileSync, writeFileSync, mkdtempSync, rmSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {pathToFileURL} from 'node:url';
const repositoryIdentity = {
  PROPERTY_PRIVATE_ID: 1078603133,
  verifyPropertyIdentity(value) {
    if (value?.id !== 1078603133 || value?.owner?.id !== 101233630 || value?.owner?.login !== 'ditrois'
        || value?.private !== true || value?.archived !== false || value?.has_issues !== true
        || !['ditrois/property', 'ditrois/property-private'].includes(value?.full_name)) {
      throw Error('Unexpected private Property tracker identity');
    }
    return value;
  },
};

export const MARKER = '<!-- ovh-production-health:v1 -->';
export const TITLE = 'OVH production health alert';
export const REPO = 'ditrois/property';
const {PROPERTY_PRIVATE_ID, verifyPropertyIdentity} = repositoryIdentity;

function openTrackerAlerts(gh, api) {
  const matches = [];
  for (let page = 1; page <= 100; page++) {
    const result = gh(['api', api + '/issues?state=open&per_page=100&page=' + page, '--jq',
      '{count:length,issues:[.[]|select((has("pull_request")|not) and .title=="OVH production health alert")|{number,title,body}]}']);
    if (!Number.isSafeInteger(result?.count) || result.count < 0 || result.count > 100 || !Array.isArray(result.issues)
        || result.issues.length > result.count) throw Error('Alert issue snapshot is incomplete');
    matches.push(...result.issues);
    if (result.count < 100) return matches;
  }
  throw Error('Alert issue pagination exceeded safe limit');
}

export function validated(report) {
  if (typeof report?.ok !== 'boolean' || !Array.isArray(report.problems)
      || report.problems.some(p => typeof p !== 'string' || p.length > 250)
      || (report.ok && report.problems.length)) throw Error('Invalid health report');
  return report;
}

export function fingerprint(problems) {
  return createHash('sha256').update(JSON.stringify([...new Set(problems)].sort())).digest('hex');
}

export function selectAlert(issues) {
  const matches = issues.filter(issue => issue.title === TITLE && issue.body?.includes(MARKER));
  if (matches.length > 1) throw Error('Multiple open OVH alerts; refusing duplicate writes');
  return matches[0];
}

export function notification(report, issue, comments = []) {
  validated(report);
  if (report.ok && report.expected_maintenance) return 'none';
  if (report.ok) return issue ? 'resolve' : 'none';
  if (!issue) return 'create';
  const notes = [issue.body, ...comments.map(c => c.body)];
  const last = notes.map(body => body?.match(/<!-- ovh-health-fingerprint:([a-f0-9]{64}) -->/)?.[1]).filter(Boolean).at(-1);
  return last === fingerprint(report.problems) ? 'none' : 'comment';
}

export function run(report, gh, runUrl, {propertyTrackerEnabled = false} = {}) {
  validated(report);
  if (propertyTrackerEnabled !== true) throw Error('Private tracker routing is mandatory');
  const api = 'repositories/' + PROPERTY_PRIVATE_ID;
  const tracker = propertyTrackerEnabled ? verifyPropertyIdentity(gh(['api', api])) : null;
  const origin = 'https://github.com/' + (tracker?.full_name ?? REPO) + '/actions/runs/';
  if (typeof runUrl !== 'string' || !runUrl.startsWith(origin) || !/^[1-9]\d*$/.test(runUrl.slice(origin.length))) {
    throw Error('Unexpected workflow URL');
  }
  const issues = tracker ? openTrackerAlerts(gh, api) : gh(['issue', 'list', '--repo', REPO, '--state', 'open', '--limit', '100',
    '--search', `"${TITLE}" in:title`, '--json', 'number,title,body']);
  if (!Array.isArray(issues) || issues.length >= 100) throw Error('Alert issue search is incomplete');
  const issue = selectAlert(issues);
  if (issue && (!Number.isSafeInteger(issue.number) || issue.number <= 0)) throw Error('Invalid alert issue');
  let comments = [];
  if (issue && !report.ok) {
    const pages = gh(['api', (tracker ? api : 'repos/' + REPO) + '/issues/' + issue.number + '/comments', '--paginate', '--slurp']);
    if (!Array.isArray(pages) || pages.some(p => !Array.isArray(p))) throw Error('Incomplete alert comment history');
    comments = pages.flat();
  }
  const action = notification(report, issue, comments);
  if (action === 'none') return {action};
  const body = report.ok
    ? `${MARKER}\nRecovery confirmed: server, scheduler, backup and public health checks passed.\n\nVerification: ${runUrl}`
    : `${MARKER}\n<!-- ovh-health-fingerprint:${fingerprint(report.problems)} -->\n` +
      `## Problems\n\n${report.problems.map(p => `- ${p}`).join('\n')}\n\n` +
      `Site: https://property.ditrois.com\n\nCheck: ${runUrl}\n\n` +
      'Inspect the server and deployment/backup records before recovery. This monitor does not restart services, restore data or retry jobs.';
  const directory = mkdtempSync(join(tmpdir(), 'ovh-alert-'));
  const file = join(directory, 'body.md');
  try {
    writeFileSync(file, body, {mode: 0o600});
    if (tracker) {
      // Recheck before any mutation; never convert the verified ID into a writable slug.
      if (verifyPropertyIdentity(gh(['api', api])).full_name !== tracker.full_name) throw Error('Property tracker changed during alert scan');
      const result = gh(['api', '-X', 'POST', action === 'create' ? api + '/issues' : api + '/issues/' + issue.number + '/comments',
        ...(action === 'create' ? ['-f', 'title=' + TITLE] : []), '-F', 'body=@' + file]);
      if (action === 'create' ? !Number.isSafeInteger(result?.number) || result.number < 1
        : !Number.isSafeInteger(result?.id) || result.id < 1) throw Error('Alert response unconfirmed');
      if (action === 'resolve') {
        verifyPropertyIdentity(gh(['api', api]));
        const closed = gh(['api', '-X', 'PATCH', api + '/issues/' + issue.number, '-f', 'state=closed', '-f', 'state_reason=completed']);
        if (closed?.state !== 'closed' || closed.number !== issue.number || closed.state_reason !== 'completed') throw Error('Alert closure unconfirmed');
      }
    } else if (action === 'create') {
      gh(['issue', 'create', '--repo', REPO, '--title', TITLE, '--body-file', file], false);
    } else {
      gh(['issue', 'comment', String(issue.number), '--repo', REPO, '--body-file', file], false);
      if (action === 'resolve') gh(['issue', 'close', String(issue.number), '--repo', REPO, '--reason', 'completed'], false);
    }
  } finally {
    rmSync(directory, {recursive: true});
  }
  return {action, issue: issue?.number};
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const report = JSON.parse(readFileSync(process.argv[2], 'utf8'));
  const gh = (args, json = true) => {
    const result = execFileSync('gh', args, {encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe']});
    return json ? JSON.parse(result) : result;
  };
  console.log(JSON.stringify(run(report, gh, process.env.MONITOR_RUN_URL, {propertyTrackerEnabled: process.env.OVH_MONITOR_TRACKER_IDENTITY === 'true'})));
  process.exitCode = report.ok ? 0 : 1;
}
