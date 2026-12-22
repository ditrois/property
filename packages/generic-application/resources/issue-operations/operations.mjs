
import __runtimeData from "../runtime-data.cjs";
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
import { incidentIssuePayload, isProblemReport, AUDIT_LABEL, INCIDENT_LABEL } from '../../.github/scripts/weekly-autopost-health-audit.mjs';
const require = createRequire(import.meta.url);
const { policyRepository, stateRepository, validateSeratusIdentity, PROPERTY_PRIVATE_ID, verifyPropertyIdentity } = require('./repository-identity.cjs');
const { findDeterministicEstimateRule, loadDeterministicEstimateRules, setProjectEstimate } = require('./deterministic-estimate.cjs');

export const OWNER = 'property-web';
export const STAGES = ['intake', 'incidents', 'assignees', 'backfill', 'estimate', 'stale', 'mirror-alert'];
export const MAINTENANCE = ['assignees', 'backfill', 'estimate'];

export async function preflight(github) {
  const property = await github.propertyRepository?.();
  const active = (await github.paginate(github.rest.repos.listForOrg, { org: __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77"), type: 'all' }))
    .filter(repo => repo?.archived === false && repo.has_issues === true);
  if (!active.length) throw Error('No active issue-enabled Ditrois repositories are visible');
  const names = new Set();
  const gates = [];
  const repositories = [];
  if (property) {
    const trackers = active.filter(repo => repo.id === PROPERTY_PRIVATE_ID);
    if (trackers.length !== 1 || verifyPropertyIdentity(trackers[0]).full_name !== property.full_name) {
      throw Error('Property tracker missing or changed in the organization snapshot');
    }
  }
  for (const repo of active) {
    validateSeratusIdentity(repo);
    if (typeof repo.full_name !== 'string') throw Error('Invalid Ditrois repository');
    const name = repo.full_name.toLowerCase();
    if (property && repo.id !== PROPERTY_PRIVATE_ID && policyRepository(name) === __runtimeData.text("extension.javascript.JS_62816c580e07d887e2b95dec")) {
      if (name !== __runtimeData.text("extension.javascript.JS_62816c580e07d887e2b95dec") || repo.private !== false || repo.visibility !== 'public'
          || property.full_name !== __runtimeData.text("extension.javascript.JS_7cf84f1a0795be66f02009dd")) throw Error('Unexpected Property repository identity in issue inventory');
      continue; // The public code repo is never a managed issue destination.
    }
    if (!/^ditrois\/[a-z0-9_.-]+$/.test(name)
      || `${__runtimeData.text("extension.javascript.JS_4a7735f80f96134d3f340b99")}${repo.name}`.toLowerCase() !== name || names.has(name)) throw Error('Invalid or duplicate Ditrois repository');
    names.add(name);
    const { data } = await github.request('GET', `/repos/${repo.full_name}/actions/variables`, { per_page: 100 });
    if (!Array.isArray(data?.variables) || data.total_count !== data.variables.length || data.total_count > 100) {
      throw Error('Ownership variable snapshot incomplete');
    }
    // Issue workflows were retired. A new repo defaults to the organization worker.
    const variable = data.variables.find(variable => variable.name === 'ISSUE_AUTOMATION_OWNER');
    const owner = variable === undefined ? OWNER : variable.value;
    if (typeof owner !== 'string') throw Error('Invalid issue automation ownership value');
    gates.push({ repository: repo.full_name, owner });
    if (owner === OWNER) repositories.push(repo);
  }
  return { repositories, gates };
}

export async function projectSnapshot(github) {
  const meta = await github.graphql(`query { organization(login:"ditrois") { projectV2(number:4) {
    id estimate:field(name:"Estimate") { ... on ProjectV2Field { id } }
    status:field(name:"Status") { ... on ProjectV2SingleSelectField { id options {id name} } }
  } } }`);
  const project = meta.organization?.projectV2;
  if (!project?.id || !project.estimate?.id || !project.status?.options?.some(o => o.name === 'Todo')) throw Error('Project #4 schema inaccessible');
  project.items = new Map();
  let cursor = null;
  for (let page = 0; page < 200; page++) {
    const data = await github.graphql(`query($id:ID!,$cursor:String) { node(id:$id) { ... on ProjectV2 {
      items(first:100,after:$cursor) { totalCount pageInfo {hasNextPage endCursor} nodes {
        id content { ... on Issue {id} }
        status:fieldValueByName(name:"Status") { ... on ProjectV2ItemFieldSingleSelectValue {updatedAt optionId} }
        estimate:fieldValueByName(name:"Estimate") { ... on ProjectV2ItemFieldNumberValue {number} }
      } }
    } } }`, { id: project.id, cursor });
    const connection = data.node?.items;
    if (!connection?.nodes || !connection.pageInfo) throw Error('Incomplete Project snapshot');
    project.count = (project.count ?? 0) + connection.nodes.length;
    for (const item of connection.nodes) if (item.content?.id) project.items.set(item.content.id, item);
    if (!connection.pageInfo.hasNextPage) {
      if (project.count !== connection.totalCount) throw Error('Project pagination count mismatch');
      return project;
    }
    if (!connection.pageInfo.endCursor || cursor === connection.pageInfo.endCursor) throw Error('Invalid Project pagination cursor');
    cursor = connection.pageInfo.endCursor;
  }
  throw Error('Project pagination exceeded safe limit');
}

async function content(github, path) {
  const response = await github.rest.repos.getContent({ owner: __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77"), repo: '.github', path, ref: 'main' });
  if (response.data.encoding !== 'base64' || !response.data.content) throw Error('Canonical policy unavailable');
  return JSON.parse(Buffer.from(response.data.content, 'base64').toString('utf8'));
}

export function mayAssign(issue, events, policy, activation) {
  return Boolean(policy && issue.state === 'open' && issue.created_at >= activation && !issue.assignees.length
    && !events.some(e => ['assigned', 'unassigned', 'transferred', 'reopened'].includes(e.event))
    && !policy.skip_labels.some(name => issue.labels.some(label => (label.name ?? label) === name)));
}

export async function intake({ github, state, repositories, activation, dryRun, now }) {
  const project = await projectSnapshot(github);
  const rules = await loadDeterministicEstimateRules(github);
  const assignments = await content(github, '.github/issue-assignment-rules.json');
  state.cursors ??= {};
  state.seen ??= {};
  let scanned = 0;
  for (const repository of repositories) {
    const repo = repository.name;
    const stateRepo = stateRepository(repository);
    const policy = assignments[policyRepository(repository.full_name)];
    const since = state.cursors[stateRepo] ?? activation;
    const issues = await github.paginate(github.rest.issues.listForRepo, {
      owner: __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77"), repo, state: 'all', since, sort: 'created', direction: 'desc',
    });
    for (const snapshot of issues) {
      if (snapshot.pull_request) continue;
      const key = `${stateRepo}:${snapshot.number}`;
      if (state.seen[key]?.updated === snapshot.updated_at) continue;
      const args = { owner: __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77"), repo, issue_number: snapshot.number };
      const issue = (await github.rest.issues.get(args)).data;
      if (issue.pull_request) continue;
      const events = await github.paginate(github.rest.issues.listEvents, args);
      if (!state.seen[key] && mayAssign(issue, events, policy, activation) && !dryRun) {
        await github.rest.issues.addAssignees({ ...args, assignees: [policy.assignee] });
      }
      let item = project.items.get(issue.node_id);
      if (!item && !dryRun) {
        const added = await github.graphql('mutation($p:ID!,$c:ID!){addProjectV2ItemById(input:{projectId:$p,contentId:$c}){item{id}}}', { p: project.id, c: issue.node_id });
        item = added.addProjectV2ItemById?.item;
        if (!item?.id) throw Error('Project addition not confirmed');
        project.items.set(issue.node_id, item);
      }
      const reopened = events.filter(e => e.event === 'reopened' && e.created_at >= activation).at(-1);
      // Do not replay a delayed event over newer human board progress.
      if (item && reopened && issue.state === 'open' && state.seen[key]?.reopened !== reopened.id
        && (!item.status?.updatedAt || item.status.updatedAt <= reopened.created_at) && !dryRun) {
        await github.graphql(`mutation($p:ID!,$i:ID!,$f:ID!,$v:String!){updateProjectV2ItemFieldValue(input:{projectId:$p,itemId:$i,fieldId:$f,value:{singleSelectOptionId:$v}}){projectV2Item{id}}}`,
          { p: project.id, i: item.id, f: project.status.id, v: project.status.options.find(o => o.name === 'Todo').id });
      }
      const rule = findDeterministicEstimateRule(rules, repository.full_name, issue);
      if (item && rule && item.estimate?.number !== Number(rule.estimate) && !dryRun) {
        await setProjectEstimate(github, { projectId: project.id, itemId: item.id, fieldId: project.estimate.id, estimate: rule.estimate });
      }
      if (!dryRun) state.seen[key] = { updated: issue.updated_at, reopened: reopened?.id };
      scanned++;
    }
    if (!dryRun) state.cursors[stateRepo] = new Date(Date.parse(now) - 120000).toISOString();
  }
  // Compact fingerprints are not a permanent copy of private issue bodies.
  return { scanned };
}

export async function incidents({ github, state, activation, dryRun, now }) {
  const { tasks } = JSON.parse(readFileSync(new URL('../recurring-issues/products.json', import.meta.url), 'utf8'));
  const retiredAudits = tasks.filter(task => task.repository === __runtimeData.text("extension.javascript.JS_62816c580e07d887e2b95dec")
    && task.enabled === false && task.retire_incident_creation === true);
  const comments = await github.paginate(args => github.request('GET', __runtimeData.text("extension.javascript.JS_6810531a4e39e974bb21d02b"), args),
    { since: state.cursor ?? activation, sort: 'updated', direction: 'asc' });
  state.seen ??= {};
  for (const comment of comments) {
    if (comment.created_at < activation || !isProblemReport(comment.body) || state.seen[comment.id]) continue;
    const number = Number(comment.issue_url.match(/\/issues\/(\d+)$/)?.[1]);
    if (!number) throw Error('Invalid source comment URL');
    const issue = (await github.rest.issues.get({ owner: __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77"), repo: 'property', issue_number: number })).data;
    if (issue.pull_request || !issue.labels.some(label => label.name === AUDIT_LABEL)) continue;
    if (retiredAudits.some(task => issue.body?.includes(`<!-- recurring-issue task=${task.id} scope=`)
      || issue.title?.startsWith(task.guard.title_prefix))) {
      if (!dryRun) state.seen[comment.id] = 'retired-autopost-audit';
      continue;
    }
    const payload = incidentIssuePayload({ issue, comment });
    const existing = (await github.paginate(github.rest.issues.listForRepo, { owner: __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77"), repo: 'property', state: 'all', labels: INCIDENT_LABEL })).filter(i => !i.pull_request);
    const duplicate = existing.find(i => i.title === payload.title || i.body?.includes(`<!-- autopost-incident-source:${comment.id} -->`));
    const previous = existing.find(i => i.state === 'open' && i.title !== payload.title);
    if (!dryRun) {
      let incident = duplicate;
      if (!duplicate && !previous) {
        for (const [name, color] of [[INCIDENT_LABEL, 'D93F0B'], ['AI task', '7057FF']]) {
          try { await github.rest.issues.createLabel({ owner: __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77"), repo: 'property', name, color }); }
          catch (error) { if (error.status !== 422) throw error; }
        }
        incident = (await github.rest.issues.create({ owner: __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77"), repo: 'property', ...payload })).data;
        if (!incident?.number) throw Error('Incident creation not confirmed');
      }
      if (incident) {
        const body = `Issue kendala dibuat otomatis: #${incident.number}`;
        const acknowledgments = await github.paginate(github.rest.issues.listComments, { owner: __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77"), repo: 'property', issue_number: number });
        if (!acknowledgments.some(c => c.body === body)) await github.rest.issues.createComment({ owner: __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77"), repo: 'property', issue_number: number, body });
      }
      state.seen[comment.id] = duplicate ? `duplicate:${duplicate.number}` : previous ? `previous-open:${previous.number}` : 'created';
    }
  }
  if (!dryRun) state.cursor = new Date(Date.parse(now) - 120000).toISOString();
  return { scanned: comments.length };
}

export async function mirrorAlert({ github, state, activation, dryRun }) {
  // Read deployment run outcomes only; never dispatch, retry, push or deploy.
  const runs = new Map();
  for (let page = 1; page <= 100; page++) {
    const response = await github.request('GET', __runtimeData.text("extension.javascript.JS_3681537b054d97f203c46c12"), { per_page: 100, page, created: `>=${activation}`, status: 'completed' });
    const result = response.data;
    if (!Array.isArray(result.workflow_runs)) throw Error('Deploy alert run history incomplete');
    for (const run of result.workflow_runs) runs.set(run.id, run);
    if (!response.headers?.get('link')?.includes('rel="next"') && result.workflow_runs.length < 100) {
      if (runs.size !== result.total_count) throw Error('Deploy run history count mismatch; refusing partial results');
      break;
    }
    if (page === 100) throw Error('Deploy run history pagination exceeded safety limit');
  }
  state.seen ??= {};
  for (const run of runs.values()) {
    const key = `${run.id}:${run.run_attempt}`;
    if (run.conclusion !== 'failure' || state.seen[key]) continue;
    const title = '🚨 Deploy mirror failed — production not deploying';
    const marker = `<!-- issue-operations:mirror:${key} -->`;
    const issues = await github.paginate(github.rest.issues.listForRepo, { owner: __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77"), repo: 'mastercpns', state: 'all' });
    const target = issues.find(i => !i.pull_request && i.title === title && i.state === 'open');
    const body = `${marker}\nDeploy mirror failed for commit ${run.head_sha}.\n\nRun: ${run.html_url}`;
    if (!dryRun) {
      if (target) {
        const comments = await github.paginate(github.rest.issues.listComments, { owner: __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77"), repo: 'mastercpns', issue_number: target.number });
        if (!target.body?.includes(marker) && !comments.some(c => c.body?.includes(marker))) await github.rest.issues.createComment({ owner: __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77"), repo: 'mastercpns', issue_number: target.number, body });
      } else if (!issues.some(i => !i.pull_request && i.body?.includes(marker))) {
        await github.rest.issues.create({ owner: __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77"), repo: 'mastercpns', title, body });
      }
      state.seen[key] = true;
    }
  }
}

export async function runStage(stage, context) {
  const target = { incidents: __runtimeData.text("extension.javascript.JS_62816c580e07d887e2b95dec"), 'mirror-alert': __runtimeData.text("extension.javascript.JS_a3dde1126a96ea1bef18b22b") }[stage];
  if (target && !context.repositories.some(repo => policyRepository(repo.full_name) === target)) return;
  if (stage === 'intake') return intake(context);
  if (stage === 'incidents') return incidents(context);
  if (stage === 'mirror-alert') return mirrorAlert(context);
  const filename = stage === 'stale' ? 'stale.cjs' : `maintenance-${stage}.cjs`;
  await require(`./${filename}`)({ github: context.github, core: context.core, state: context.state, repositories: context.repositories });
}
