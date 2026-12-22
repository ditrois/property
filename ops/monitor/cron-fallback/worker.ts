const TRACKER_ID = 1078603133;
const TRACKER = 'https://api.github.com/repositories/' + TRACKER_ID;
const WORKFLOW_ID = 442645395;
const MAX_JSON_BYTES = 128 * 1024;
const FRESH_MS = 14 * 60_000;
const ACTIVE_MS = 20 * 60_000;
const ACTIVE = new Set(['queued', 'in_progress', 'requested', 'waiting', 'pending']);

type Run = {id: number; created_at: string; head_branch: string; status: string;
  conclusion: string | null; html_url: string};
type TrackerName = 'ditrois/property' | 'ditrois/property-private';
type ClockEnv = Pick<Env, 'MONITOR_FALLBACK_ENABLED' | 'GITHUB_MONITOR_TOKEN'>;
type Result = {action: string; run_id?: number; run_url?: string; scheduled_at: string;
  repository_id?: number; workflow_runs_read?: number};
class ClockError extends Error {}

async function boundedJson(response: Response): Promise<unknown> {
  const reader = response.body?.getReader();
  if (!reader) throw new ClockError('GitHub returned an empty run list');
  const decoder = new TextDecoder();
  let bytes = 0;
  let text = '';
  try {
    for (;;) {
      const {done, value} = await reader.read();
      if (done) break;
      bytes += value.byteLength;
      if (bytes > MAX_JSON_BYTES) throw new ClockError('GitHub run list exceeds size limit');
      text += decoder.decode(value, {stream: true});
    }
    text += decoder.decode();
    try {return JSON.parse(text);} catch {throw new ClockError('Invalid GitHub JSON');}
  } finally {
    await reader.cancel();
    reader.releaseLock();
  }
}

function trackerName(value: unknown): TrackerName {
  if (!value || typeof value !== 'object') throw new ClockError('Private Property tracker identity unavailable');
  const r = value as Record<string, unknown>;
  const owner = r.owner && typeof r.owner === 'object' && 'login' in r.owner ? r.owner.login : null;
  if (r.id !== TRACKER_ID || owner !== 'ditrois' || r.private !== true || r.visibility !== 'private'
    || r.archived !== false || r.disabled !== false || r.has_issues !== true
    || (r.full_name !== 'ditrois/property' && r.full_name !== 'ditrois/property-private')
    || r.full_name !== 'ditrois/' + r.name) throw new ClockError('Private Property tracker identity unavailable');
  return r.full_name;
}

function isRun(value: unknown): value is Run {
  if (!value || typeof value !== 'object') return false;
  const r = value as Record<string, unknown>;
  return Number.isSafeInteger(r.id) && Number(r.id) > 0 && typeof r.created_at === 'string'
    && Number.isFinite(Date.parse(r.created_at)) && r.head_branch === 'prod'
    && typeof r.status === 'string' && (r.status === 'completed' || ACTIVE.has(r.status))
    && (r.conclusion === null || typeof r.conclusion === 'string')
    && (r.html_url === 'https://github.com/ditrois/property/actions/runs/' + r.id
      || r.html_url === 'https://github.com/ditrois/property-private/actions/runs/' + r.id)
    && !!r.repository && typeof r.repository === 'object' && 'id' in r.repository && r.repository.id === TRACKER_ID;
}

export async function tick(env: ClockEnv, scheduledTime: number,
  request: typeof fetch = fetch, now: number = Date.now()): Promise<Result> {
  if (!Number.isFinite(scheduledTime) || !Number.isFinite(now)
    || scheduledTime > now + 60_000 || now - scheduledTime > 15 * 60_000) {
    throw new ClockError('Invalid or expired scheduler slot');
  }
  const scheduled_at = new Date(scheduledTime).toISOString();
  const mode = env.MONITOR_FALLBACK_ENABLED;
  if (mode !== 'true' && mode !== 'read-only') return {action: 'disabled', scheduled_at};
  if (!env.GITHUB_MONITOR_TOKEN?.startsWith('github_pat_')) {
    throw new ClockError('A repository-limited fine-grained GitHub token is required');
  }
  const headers = {
    Authorization: `Bearer ${env.GITHUB_MONITOR_TOKEN}`,
    Accept: 'application/vnd.github+json',
    'X-GitHub-Api-Version': '2022-11-28',
    'User-Agent': 'ditrois-property-monitor-clock',
  };
  const metadata = await request(TRACKER, {
    method: 'GET', headers, redirect: 'error', signal: AbortSignal.timeout(15_000),
  });
  if (!metadata.ok) throw new ClockError('GitHub tracker HTTP ' + metadata.status);
  const name = trackerName(await boundedJson(metadata));
  // Resolve by immutable repository ID first; Actions uses its documented
  // canonical owner/name route and the stable workflow ID, not a stale alias.
  const workflow = `https://api.github.com/repos/${name}/actions/workflows/${WORKFLOW_ID}`;
  const runUrl = (id: number) => 'https://github.com/' + name + '/actions/runs/' + id;
  const response = await request(`${workflow}/runs?branch=prod&per_page=5`, {
    method: 'GET', headers, redirect: 'error', signal: AbortSignal.timeout(15_000),
  });
  if (!response.ok) throw new ClockError(`GitHub run-list HTTP ${response.status}`);
  const data = await boundedJson(response);
  if (!data || typeof data !== 'object' || !('workflow_runs' in data)
    || !Array.isArray(data.workflow_runs) || data.workflow_runs.length > 5
    || !data.workflow_runs.every(isRun)) throw new ClockError('Invalid GitHub run list');
  const runs = data.workflow_runs as Run[];
  if (runs.some(r => Date.parse(r.created_at) > now + 60_000)) {
    throw new ClockError('GitHub run timestamp is in the future');
  }
  if (mode === 'read-only') {
    return {action: 'read_only_ok', repository_id: TRACKER_ID, workflow_runs_read: runs.length, scheduled_at};
  }
  const active = runs.find(r => ACTIVE.has(r.status));
  if (active) {
    if (now - Date.parse(active.created_at) > ACTIVE_MS) throw new ClockError('GitHub monitor run is stuck active');
    return {action: 'already_active', run_id: active.id, run_url: runUrl(active.id), scheduled_at};
  }
  const fresh = runs.find(r => r.conclusion === 'success' && now - Date.parse(r.created_at) < FRESH_MS);
  if (fresh) return {action: 'recent_success', run_id: fresh.id, run_url: runUrl(fresh.id), scheduled_at};
  const dispatch = await request(`${workflow}/dispatches`, {
    method: 'POST', headers: {...headers, 'Content-Type': 'application/json'},
    body: JSON.stringify({ref: 'prod', inputs: {trigger_source: 'cloudflare', scheduled_at}}),
    redirect: 'error', signal: AbortSignal.timeout(15_000),
  });
  if (dispatch.status !== 204) throw new ClockError(`GitHub dispatch HTTP ${dispatch.status}`);
  // Do not replay an ambiguous POST. The next cron checks GitHub's run history.
  return {action: 'dispatched', scheduled_at};
}

export default {
  async scheduled(controller, env) {
    try {
      console.log(JSON.stringify(await tick(env, controller.scheduledTime)));
    } catch (error) {
      // Never log upstream bodies, request headers, environment or credentials.
      console.error(JSON.stringify({action: 'error', scheduled_at: new Date(controller.scheduledTime).toISOString(),
        message: error instanceof ClockError ? error.message : 'Clock execution failed'}));
      throw new Error('Property monitoring clock failed; inspect its structured result');
    }
  },
  fetch() {return new Response('Not found', {status: 404});},
} satisfies ExportedHandler<Env>;

