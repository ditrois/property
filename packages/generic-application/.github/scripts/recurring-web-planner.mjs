
import __runtimeData from "../../resources/runtime-data.cjs";
// Run the existing Marketplace planners without giving them GitHub write
// credentials. GETs read a fully-paginated snapshot; writes become a local
// journal which Laravel validates/applies under its durable execution lock.
import { readFileSync, writeFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';

export function createGitHubBridge(issues, record) {
  const snapshot = structuredClone(issues);
  return async (url, options = {}) => {
    const request = new URL(url);
    const method = (options.method ?? 'GET').toUpperCase();
    if (!/^\/repos\/ditrois\/[^/]+\/issues(?:\/\d+)?$/.test(request.pathname)) {
      throw new Error('Unsupported GitHub planner route.');
    }
    if (method === 'GET') {
      const state = request.searchParams.get('state') ?? 'open';
      const labels = (request.searchParams.get('labels') ?? '').split(',').filter(Boolean);
      const filtered = snapshot.filter((issue) => (state === 'all' || issue.state === state)
        && labels.every((label) => issue.labels.some((item) => (item.name ?? item) === label)));
      // The snapshot already includes ALL pages. Return it whole so legacy
      // planners that fetched only 100 issues cannot miss an older open task.
      return Response.json(filtered);
    }
    if (!['POST', 'PATCH'].includes(method)) throw new Error('Unsupported planner mutation.');
    const payload = JSON.parse(options.body);
    const number = Number(request.pathname.split('/')[5]);
    const existing = Number.isInteger(number) ? snapshot.find((issue) => issue.number === number) : null;
    if (method === 'PATCH' && !existing) throw new Error('Planner tried to patch an unknown issue.');
    const result = { ...(existing ?? { number: __runtimeData.value("extension.javascript.JS_8b2210437010c3b0246adf3f") + snapshot.length, state: 'open', labels: [], assignees: [] }), ...payload };
    // Persist the exact offline result identity with the operation. Laravel
    // must replace ledger references only after GitHub confirms the real ID.
    record({ method, path: request.pathname, payload, number: existing?.number ?? null, planned_number: result.number });
    if (payload.labels) result.labels = payload.labels.map((name) => ({ name }));
    if (payload.assignees) result.assignees = payload.assignees.map((login) => ({ login }));
    if (existing) Object.assign(existing, result); else snapshot.push(result);
    return Response.json(result, { status: method === 'POST' ? 201 : 200 });
  };
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const [script, snapshotPath, journalPath] = process.argv.slice(2);
  if (!script || !snapshotPath || !journalPath) throw new Error('Script, snapshot and journal paths required.');
  const issues = JSON.parse(readFileSync(snapshotPath, 'utf8'));
  const journal = [];
  writeFileSync(journalPath, '[]');
  const bridge = createGitHubBridge(issues, (operation) => {
    journal.push(operation);
    writeFileSync(journalPath, JSON.stringify(journal));
  });
  const originalFetch = globalThis.fetch;
  const api = new URL(process.env.PROPERTY_API_BASE);
  globalThis.fetch = (url, options = {}) => {
    const target = new URL(url);
    if (target.origin === 'https://api.github.com') return bridge(url, options);
    if (target.origin !== api.origin || !target.pathname.startsWith(`${api.pathname.replace(/\/$/, '')}/`)
        || (options.method ?? 'GET') !== 'GET') throw new Error('Planner may only read the configured Property API.');
    // Never pass a token/header supplied by a planner to the Property API.
    return originalFetch(url, { signal: AbortSignal.timeout(30000) });
  };
  await import(pathToFileURL(script).href);
}
