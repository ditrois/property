'use strict';

// Existing operational policy, limited to the ownership-checked snapshot.
module.exports = async function ({ github, core, repositories }) {
  if (!Array.isArray(repositories)) throw Error('Managed repository snapshot required');
  const dryRun = process.env.DRY_RUN === 'true';
  
  if (dryRun) core.info('DRY RUN — tidak ada perubahan yang ditulis.');
  
  const repos = repositories;
  
  let scanned = 0, fixed = 0;
  
  for (const r of repos) {
    if (r.archived || !r.has_issues) continue;
    const owner = r.owner.login;
    const repo = r.name;
  
    const issues = await github.paginate(github.rest.issues.listForRepo, {
      owner, repo, state: 'open', per_page: 100,
    });
  
    for (const issue of issues) {
      if (issue.pull_request) continue; // lewati PR
      // Skip if "Perlu Perhatian Manager" label — boleh multi-assignee
      const issueLabels = issue.labels.map(l => l.name);
      if (issueLabels.includes("Perlu Perhatian Manager")) continue;
      scanned++;
      const assignees = issue.assignees || [];
      if (assignees.length < 2) continue;
  
      const number = issue.number;
      const keep = assignees[0].login;
      const remove = assignees.slice(1).map(a => a.login);
      const mentionAll = assignees.map(a => '@' + a.login).join(' ');
  
      core.info(`FIX ${repo}#${number} — ${assignees.length} assignee, pertahankan @${keep}, lepas ${remove.join(', ')}`);
      fixed++;
  
      if (!dryRun) {
        // Komentar dulu (semua assignee masih ter-tag), baru lepas.
        await github.rest.issues.createComment({
          owner, repo, issue_number: number,
          body: `Halo ${mentionAll},\n\n` +
            `Issue ini memiliki lebih dari 1 assignee. Sesuai aturan, ` +
            `**1 issue hanya boleh memiliki 1 assignee**.\n\n` +
            `Assignee untuk issue ini dipertahankan hanya **@${keep}**, ` +
            `dan assignee lainnya dilepas secara otomatis.\n\n` +
            `Jika pekerjaan ini memang membutuhkan 2 orang atau lebih, mohon ` +
            `**pecah menjadi beberapa issue terpisah** dengan deskripsi tugas ` +
            `yang jelas untuk masing-masing orang.\n\n` +
            `_Komentar ini dibuat otomatis._`,
        });
        await github.rest.issues.removeAssignees({
          owner, repo, issue_number: number, assignees: remove,
        }).catch((e) => core.warning(`Gagal lepas assignee di ${repo}#${number}: ${e.message}`));
      }
    }
  }
  
  core.notice(`Selesai. Discan: ${scanned} issue · diperbaiki (multi-assignee): ${fixed}${dryRun ? ' (DRY RUN)' : ''}`);
};
