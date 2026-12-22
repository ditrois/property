'use strict';
const __runtimeData = require("../runtime-data.cjs");


// Existing operational policy, limited to the ownership-checked snapshot.
module.exports = async function ({ github, core, repositories }) {
  if (!Array.isArray(repositories)) throw Error('Managed repository snapshot required');
  const ORG = __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77");
  const PROJECT_NUMBER = 4;
  const FIELD_NAME = 'Estimate';
  const dryRun = process.env.DRY_RUN === 'true';
  const {
    findDeterministicEstimateRule,
    loadDeterministicEstimateRules,
    setProjectEstimate,
  } = require('./deterministic-estimate.cjs');
  if (dryRun) core.info('DRY RUN — tidak menambah item ke board.');
  
  // 1) Project id, Estimate field, and central deterministic rules.
  const meta = await github.graphql(`
    query($org:String!,$num:Int!){
      organization(login:$org){
        projectV2(number:$num){
          id
          field(name:"${FIELD_NAME}"){ ... on ProjectV2FieldCommon { id name } }
        }
      }
    }`,
    { org: ORG, num: PROJECT_NUMBER });
  const project = meta.organization.projectV2;
  const projectId = project.id;
  const fieldId = project.field?.id;
  if (!fieldId) {
    core.setFailed(`Field "${FIELD_NAME}" tidak ditemukan di project #${PROJECT_NUMBER}.`);
    return;
  }
  const rules = await loadDeterministicEstimateRules(github);
  
  // 2) Kumpulkan node id konten yang SUDAH ada di board.
  const onBoard = new Set();
  let cursor = null, hasNext = true;
  while (hasNext) {
    const res = await github.graphql(`
      query($id:ID!,$cursor:String){
        node(id:$id){ ... on ProjectV2 {
          items(first:100, after:$cursor){
            pageInfo{ hasNextPage endCursor }
            nodes{ content{ __typename ... on Issue { id } ... on PullRequest { id } } }
          }
        } }
      }`, { id: projectId, cursor });
    const conn = res.node.items;
    for (const n of conn.nodes) { if (n.content && n.content.id) onBoard.add(n.content.id); }
    hasNext = conn.pageInfo.hasNextPage; cursor = conn.pageInfo.endCursor;
  }
  core.info(`Item sudah di board: ${onBoard.size}`);
  
  // 3) Loop repo → open issue yang belum di board → tambahkan.
  const repos = repositories;
  let added = 0, estimated = 0, scanned = 0, failed = 0;
  for (const r of repos) {
    if (r.archived || !r.has_issues) continue;
    const owner = r.owner.login, repo = r.name;
    const issues = await github.paginate(github.rest.issues.listForRepo, { owner, repo, state: 'open', per_page: 100 });
    for (const issue of issues) {
      if (issue.pull_request) continue;
      scanned++;
      if (onBoard.has(issue.node_id)) continue;
      const repository = `${owner}/${repo}`;
      const rule = findDeterministicEstimateRule(rules, repository, issue);
      core.info(
        `ADD ${repo}#${issue.number} — ${issue.title}`
        + (rule ? ` · Estimate=${rule.estimate}h (${rule.name})` : ''),
      );
      if (!dryRun) {
        try {
          const addedItem = await github.graphql(`
            mutation($p:ID!,$c:ID!){ addProjectV2ItemById(input:{ projectId:$p, contentId:$c }){ item{ id } } }`,
            { p: projectId, c: issue.node_id });
          onBoard.add(issue.node_id);
          if (rule) {
            await setProjectEstimate(github, {
              projectId,
              itemId: addedItem.addProjectV2ItemById.item.id,
              fieldId,
              estimate: rule.estimate,
            });
            estimated++;
          }
        } catch (e) { failed++; core.warning(`Gagal tambah ${repo}#${issue.number}: ${e.message}`); continue; }
      }
      added++;
    }
  }
  core.notice(`Selesai. Open issue discan: ${scanned} · ditambahkan ke board: ${added} · deterministic estimate: ${estimated} · gagal: ${failed}${dryRun ? ' (DRY RUN)' : ''}`);
};
