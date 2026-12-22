'use strict';
const __runtimeData = require("../runtime-data.cjs");


// Existing operational policy, limited to the ownership-checked snapshot.
module.exports = async function ({ github, core, repositories }) {
  if (!Array.isArray(repositories)) throw Error('Managed repository snapshot required');
  const managed = new Set(repositories.map(repo => repo.full_name.toLowerCase()));
  const ORG = __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77");
  const PROJECT_NUMBER = 4;
  const FIELD_NAME = 'Estimate';
  const dryRun = process.env.DRY_RUN === 'true';
  const estimateHours = require('./ai-estimate.cjs');
  const DRY_SAMPLE = 20;
  const {
    findDeterministicEstimateRule,
    loadDeterministicEstimateRules,
    setProjectEstimate,
  } = require('./deterministic-estimate.cjs');
  
  if (dryRun) core.info(`DRY RUN — estimasi maksimal ${DRY_SAMPLE} issue, tidak menulis ke board.`);
  
  // 1) Project id + field id.
  const meta = await github.graphql(`
    query($org:String!,$num:Int!){
      organization(login:$org){
        projectV2(number:$num){
          id
          field(name:"${FIELD_NAME}"){ ... on ProjectV2FieldCommon { id name } }
        }
      }
    }`, { org: ORG, num: PROJECT_NUMBER });
  const projectId = meta.organization.projectV2.id;
  const field = meta.organization.projectV2.field;
  if (!field || !field.id) {
    core.setFailed(`Field "${FIELD_NAME}" tidak ditemukan di project #${PROJECT_NUMBER}.`);
    return;
  }
  const fieldId = field.id;
  const rules = await loadDeterministicEstimateRules(github);
  
  // 2) Kumpulkan kandidat: open Issue di board yang belum punya Estimate.
  const candidates = [];
  let cursor = null, hasNext = true, totalItems = 0, expectedTotal = null;
  const seen = new Set();
  let pages = 0;
  while (hasNext) {
    if (++pages > 200) throw Error('Project pagination exceeded safe limit');
    const res = await github.graphql(`
      query($id:ID!,$cursor:String){
        node(id:$id){ ... on ProjectV2 {
          items(first:100, after:$cursor){
            totalCount
            pageInfo{ hasNextPage endCursor }
            nodes{
              id
              est: fieldValueByName(name:"${FIELD_NAME}"){ ... on ProjectV2ItemFieldNumberValue { number } }
              content{
                __typename
                ... on Issue {
                  id number url repository{ nameWithOwner }
                  assignees(first: 1){ totalCount }
                }
              }
            }
          }
        } }
      }`, { id: projectId, cursor });
    const conn = res.node?.items;
    if (!Array.isArray(conn?.nodes) || typeof conn.pageInfo?.hasNextPage !== 'boolean' || !Number.isInteger(conn.totalCount)
      || (expectedTotal !== null && expectedTotal !== conn.totalCount)) throw Error('Incomplete or changing Project snapshot');
    expectedTotal = conn.totalCount;
    for (const n of conn.nodes) {
      if (!n?.id || seen.has(n.id)) throw Error('Duplicate or invalid Project item');
      seen.add(n.id);
      totalItems++;
      const c = n.content;
      if (!c || c.__typename !== 'Issue') continue;
      if (!managed.has(c.repository?.nameWithOwner?.toLowerCase())) continue;
      if (typeof c.id !== 'string' || typeof c.url !== 'string' || !Number.isInteger(c.number)) throw Error('Invalid Estimate issue identity');
      // Estimasi issue OPEN maupun CLOSED, asalkan punya assignee.
      if ((c.assignees?.totalCount || 0) === 0) continue; // lewati issue tanpa assignee
      if (n.est && n.est.number != null) continue; // sudah ada estimasi
      candidates.push({
        itemId: n.id,
        issueId: c.id,
        number: c.number,
        repo: c.repository?.nameWithOwner,
        url: c.url,
      });
    }
    hasNext = conn.pageInfo.hasNextPage;
    if (hasNext && (!conn.pageInfo.endCursor || conn.pageInfo.endCursor === cursor)) throw Error('Invalid Project pagination cursor');
    cursor = conn.pageInfo.endCursor;
  }
  if (totalItems !== expectedTotal) throw Error('Project pagination count mismatch');
  core.checkpoint?.({ phase: 'candidates', project_items: totalItems, candidates: candidates.length });
  core.info(`Item board: ${totalItems} · kandidat (issue ber-assignee tanpa estimasi): ${candidates.length}`);
  
  // 4) Proses.
  const work = dryRun ? candidates.slice(0, DRY_SAMPLE) : candidates;
  let done = 0, deterministic = 0, ai = 0, failed = 0;
  for (const it of work) {
    try {
      // Heavy text is fetched only for missing estimates, never for every board item.
      // Recheck identity and value before any AI request or mutation.
      const data = await github.graphql(`query($id:ID!){node(id:$id){... on ProjectV2Item {
        id isArchived project{id}
        est:fieldValueByName(name:"Estimate"){... on ProjectV2ItemFieldNumberValue{number}}
        content{__typename ... on Issue{id number title body url repository{nameWithOwner}
          assignees(first:1){totalCount} labels(first:100){totalCount nodes{name}}
          comments(last:30){nodes{author{login} body}}
        }}
      }}}`, { id: it.itemId });
      const item = data.node;
      const issue = item?.content;
      if (item?.id !== it.itemId || item.project?.id !== projectId || issue?.id !== it.issueId
        || issue.__typename !== 'Issue' || issue.url !== it.url || issue.repository?.nameWithOwner !== it.repo
        || !Array.isArray(issue.labels?.nodes) || !Number.isInteger(issue.labels.totalCount)
        || issue.labels.totalCount !== issue.labels.nodes.length || !Array.isArray(issue.comments?.nodes)) throw Error('Estimate candidate readback mismatch');
      if (item.isArchived || (item.est && item.est.number != null) || !issue.assignees?.totalCount) continue;
      Object.assign(it, {title: issue.title, body: issue.body, labels: issue.labels.nodes.map(l => l.name),
        comments: (issue.comments?.nodes ?? []).filter(c => c.body && !c.body.includes('_Komentar ini dibuat otomatis._'))
          .map(c => `@${c.author?.login || 'unknown'}: ${c.body}`).join('\n\n')});
      const rule = findDeterministicEstimateRule(rules, it.repo, it);
      if (dryRun && !rule) continue; // Shadow never incurs an AI request or sends issue text.
      const hours = rule
        ? Number(rule.estimate)
        : await estimateHours(it.title, it.body, it.comments);
      core.info(
        `${dryRun ? '[dry] ' : ''}${hours} jam`
        + `${rule ? ` (${rule.name})` : ' (DeepSeek)'}`
        + ` — ${it.url} — ${it.title}`,
      );
      if (!dryRun) {
        const fresh = (await github.graphql(`query($id:ID!){node(id:$id){... on ProjectV2Item {
          id isArchived project{id} est:fieldValueByName(name:"Estimate"){... on ProjectV2ItemFieldNumberValue{number}}
        }}}`, { id: it.itemId })).node;
        if (fresh?.id !== it.itemId || fresh.project?.id !== projectId) throw Error('Estimate item moved during calculation');
        if (fresh.isArchived || (fresh.est && fresh.est.number != null)) continue;
        await setProjectEstimate(github, {
          projectId,
          itemId: it.itemId,
          fieldId,
          estimate: hours,
        });
      }
      if (rule) deterministic++; else ai++;
      done++;
      if (done % 20 === 0) core.info(`...progress ${done}/${work.length}`);
    } catch (e) {
      failed++;
      core.warning(`Gagal estimasi ${it.repo}#${it.number}: ${e.message}`);
      // Preserve the originating failure, and do not spend more AI requests
      // after the transport has forbidden all subsequent writes.
      if (github.blocked) break;
    }
  }
  
  core.notice(`Selesai. Kandidat: ${candidates.length} · diproses: ${work.length} · deterministic: ${deterministic} · DeepSeek: ${ai} · berhasil: ${done} · gagal: ${failed}${dryRun ? ` (DRY RUN, sample ${DRY_SAMPLE})` : ''}`);
};
