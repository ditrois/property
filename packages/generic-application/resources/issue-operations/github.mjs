
import __runtimeData from "../runtime-data.cjs";
import { createHash } from 'node:crypto';
import repositoryIdentity from './repository-identity.cjs';

const { PROPERTY_PRIVATE_ID, PROPERTY_PATH, verifyPropertyIdentity } = repositoryIdentity;
const PROPERTY_ID_PATH = '/repositories/' + PROPERTY_PRIVATE_ID;
const propertyJournalPath = path => String(path).replace(PROPERTY_PATH, __runtimeData.text("extension.javascript.JS_9bfd3101d01473a8a641d142"));
const safeError = message => String(message).replace(/(?:github_pat_|gh[pousr]_)[A-Za-z0-9_]+/g, '[redacted]').slice(0, 350);
// Receipt comparison only. This never redirects an API request or rewrites a journal.
const privateReceiptPath = path => String(path).replace(/^\/repos\/ditrois\/seratus-art(?=\/|$)/i, __runtimeData.text("extension.javascript.JS_1b851a7810bb36a029056f31"));
const privateIssuePath = path => /^\/repos\/ditrois\/seratus-art-private(?:\/|$)/i.test(path);

/** Journals are append-only: a later verified receipt resolves the earlier intent. */
export function unresolvedWrites(journal) {
  const latest = new Map();
  for (const entry of journal) latest.set(`${entry.method}|${entry.path}|${entry.fingerprint}`, entry);
  return [...latest.values()].filter(entry => ['intent', 'uncertain'].includes(entry.status));
}

const endpoints = {
  repos: {
    listForOrg: ['GET', '/orgs/{org}/repos'],
    getContent: ['GET', '/repos/{owner}/{repo}/contents/{path}'],
  },
  issues: {
    listForRepo: ['GET', '/repos/{owner}/{repo}/issues'],
    get: ['GET', '/repos/{owner}/{repo}/issues/{issue_number}'],
    listComments: ['GET', '/repos/{owner}/{repo}/issues/{issue_number}/comments'],
    listEvents: ['GET', '/repos/{owner}/{repo}/issues/{issue_number}/events'],
    create: ['POST', '/repos/{owner}/{repo}/issues'],
    createComment: ['POST', '/repos/{owner}/{repo}/issues/{issue_number}/comments'],
    addAssignees: ['POST', '/repos/{owner}/{repo}/issues/{issue_number}/assignees'],
    removeAssignees: ['DELETE', '/repos/{owner}/{repo}/issues/{issue_number}/assignees'],
    createLabel: ['POST', '/repos/{owner}/{repo}/labels'],
    addLabels: ['POST', '/repos/{owner}/{repo}/issues/{issue_number}/labels'],
    removeLabel: ['DELETE', '/repos/{owner}/{repo}/issues/{issue_number}/labels/{name}'],
    update: ['PATCH', '/repos/{owner}/{repo}/issues/{issue_number}'],
  },
};

/** Built-in fetch only; never install or execute code fetched from GitHub. */
export class GitHub {
  constructor({ token, dryRun, journal, resume = [], fetcher = fetch, limit = 1800, propertyTrackerEnabled = false }) {
    Object.assign(this, { token, dryRun, journal, resume, fetcher, limit, propertyTrackerEnabled });
    this.count = 0;
    this.started = Date.now();
    this.blocked = false;
    this.rest = Object.fromEntries(Object.entries(endpoints).map(([group, methods]) => [group,
      Object.fromEntries(Object.entries(methods).map(([name, [method, template]]) => [name,
        Object.assign(async args => {
          const values = { ...args };
          const path = template.replace(/\{(\w+)\}/g, (_, key) => {
            const value = values[key]; delete values[key];
            if (value == null) throw Error('Missing endpoint parameter');
            return key === 'path' ? value.split('/').map(encodeURIComponent).join('/') : encodeURIComponent(value);
          });
          return this.request(method, path, values);
        }, { method, template }),
      ])),
    ]));
  }

  async propertyRepository({ refresh = false } = {}) {
    if (!this.propertyTrackerEnabled) return null;
    if (!this.propertyTracker || refresh) {
      this.propertyTracker = null;
      this.propertyTracker = verifyPropertyIdentity((await this.request('GET', PROPERTY_ID_PATH)).data);
    }
    return this.propertyTracker;
  }

  async request(method, path, args = {}) {
    // This former private namespace is being reused by the public code repo.
    // Never follow an old receipt/selector into it, including during recovery.
    if (/^\/repos\/ditrois\/seratus-art(?:\/|$)/i.test(path)) throw Error('Seratus issue API target must be seratus-art-private');
    const propertyMetadata = this.propertyTrackerEnabled && method === 'GET' && path === PROPERTY_ID_PATH;
    if (!propertyMetadata && !/^\/(repos\/ditrois\/|orgs\/ditrois(?:\/|$)|graphql$)/i.test(path)) throw Error('Outside Ditrois scope');
    const write = method !== 'GET' && !(path === '/graphql' && !/^\s*mutation\b/.test(args.query));
    if (write && this.dryRun) throw Error('Dry run rejected a write');
    if (write && this.blocked) throw Error('Writes blocked after uncertain response');
    if (!this.propertyTrackerEnabled && /^\/repos\/ditrois\/property-private(?:\/|$)/i.test(path)) {
      throw Error('The renamed Property tracker requires numeric identity routing');
    }
    const property = this.propertyTrackerEnabled && PROPERTY_PATH.test(path);
    let requestPath = path;
    if (property) {
      if (write && unresolvedWrites(this.resume).some(entry => PROPERTY_PATH.test(entry.path))) {
        throw Error('Historical Property write outcome remains uncertain; reconcile before any private mutation');
      }
      await this.propertyRepository({ refresh: write });
      requestPath = path.replace(PROPERTY_PATH, PROPERTY_ID_PATH);
      path = propertyJournalPath(path);
    }
    if (write && privateIssuePath(path) && unresolvedWrites(this.resume).some(entry => privateIssuePath(privateReceiptPath(entry.path)))) {
      throw Error('Historical Seratus write outcome remains uncertain; reconcile before any private mutation');
    }
    if (++this.count > this.limit || Date.now() - this.started > 540000) throw Error('API budget exhausted');
    const record = write ? { method, path, fingerprint: createHash('sha256').update(JSON.stringify(args)).digest('hex'), status: 'intent' } : null;
    if (record) record.target = path === '/graphql' ? args.variables : {
      ...(args.title ? { title: args.title } : {}), ...(args.name ? { label: args.name } : {}),
      ...(args.body?.match(/<!--[\s\S]*?-->/)?.[0] ? { marker: args.body.match(/<!--[\s\S]*?-->/)[0] } : {}),
    };
    const confirmed = record && this.resume.find(entry => entry.status === 'confirmed' && entry.fingerprint === record.fingerprint
      && (entry.path === path || (property && propertyJournalPath(entry.path) === path)
        || (privateIssuePath(path) && privateReceiptPath(entry.path) === path)) && entry.method === method);
    if (confirmed) return { data: confirmed.result, headers: new Headers() };
    if (record) this.journal(record);
    try {
      const url = new URL('https://api.github.com' + requestPath);
      if (method === 'GET') for (const [key, value] of Object.entries(args)) if (value != null) url.searchParams.set(key, value);
      const response = await this.fetcher(url, {
        method, redirect: 'error', signal: AbortSignal.timeout(30000),
        headers: { Authorization: `Bearer ${this.token}`, Accept: 'application/vnd.github+json', 'X-GitHub-Api-Version': '2022-11-28', 'Content-Type': 'application/json' },
        ...(method === 'GET' ? {} : { body: JSON.stringify(args) }),
      });
      if (record) record.response = {
        status: response.status,
        request_id: response.headers.get('x-github-request-id'),
        required_permissions: response.headers.get('x-accepted-github-permissions'),
      };
      if (!response.ok) {
        const error = Error(`GitHub HTTP ${response.status}`); error.status = response.status;
        // 5xx and timeouts may follow a successful server-side mutation.
        if (record && response.status < 500) { record.status = 'rejected'; this.journal(record); }
        throw error;
      }
      const data = response.status === 204 ? null : await response.json();
      if (data?.errors?.length) {
        if (record) record.response.graphql_errors = data.errors.slice(0, 5).map(error => ({
          type: safeError(error.type ?? error.extensions?.code ?? 'UNKNOWN'),
          message: safeError(error.message ?? 'GraphQL error'),
        }));
        throw Error('GraphQL operation failed; inspect journal before retry');
      }
      if (write && method === 'POST' && /\/issues(?:\/\d+\/comments)?$/.test(path) && (!Number.isInteger(data?.id) || data.id <= 0)) throw Error('Creation response incomplete; reconcile before retry');
      if (record) {
        record.status = 'confirmed';
        record.result = path === '/graphql' ? { data: data.data } : data && { id: data.id, number: data.number, node_id: data.node_id };
        this.journal(record);
      }
      if (Number(response.headers.get('x-ratelimit-remaining') ?? 1000) < 150) throw Error('API reserve reached');
      return { data, headers: response.headers };
    } catch (error) {
      if (record?.status === 'intent') {
        this.blocked = true;
        record.status = 'uncertain';
        record.error = safeError(error.message);
        this.journal(record);
      }
      throw error;
    }
  }

  async paginate(method, args) {
    const result = [];
    for (let page = 1; page <= 100; page++) {
      const response = await method({ ...args, per_page: 100, page });
      if (!Array.isArray(response.data)) throw Error('Incomplete paginated response');
      result.push(...response.data);
      if (!response.headers.get('link')?.includes('rel="next"') && response.data.length < 100) return result;
    }
    throw Error('Pagination limit exceeded; refusing partial result');
  }

  async graphql(query, variables = {}) {
    return (await this.request('POST', '/graphql', { query, variables })).data.data;
  }
}
