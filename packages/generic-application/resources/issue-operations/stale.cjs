'use strict';
const __runtimeData = require("../runtime-data.cjs");

const { stateRepository } = require('./repository-identity.cjs');
module.exports = async function ({ github, core, state = {}, repositories }) {
if (!Array.isArray(repositories)) throw Error('Managed repository snapshot required');
const STALE_DAYS = 7;
const CLOSE_DAYS = 3;
const LABEL_UPDATE = 'Perlu Pembaruan';
const LABEL_MANAGER = 'Perlu Perhatian Manager';
const LABEL_SKIP = 'Skip Stale';
const MARK_UPDATE = '<!-- stale-bot:perlu-pembaruan -->';
const MARK_MANAGER = '<!-- stale-bot:perlu-perhatian-manager -->';
const MARK_CLOSED = '<!-- stale-bot:ditutup-not-planned -->';
const dryRun = process.env.DRY_RUN === 'true';
const now = Date.now();
const days = (ms) => ms / __runtimeData.value("extension.javascript.JS_619d6a33617fad349ba0aa57");
const hasSkipLabel = labels => labels.some(label =>
  (typeof label === 'string' ? label : label.name).toLowerCase() === LABEL_SKIP.toLowerCase());

if (dryRun) core.info('DRY RUN — tidak ada perubahan yang ditulis.');

async function ensureLabel(owner, repo, name, color, description) {
  if (dryRun) return;
  try {
    await github.rest.issues.createLabel({ owner, repo, name, color, description });
  } catch (e) {
    if (e.status !== 422) throw e; // 422 = sudah ada
  }
}

const repos = repositories;

let flagged = 0, cleared = 0, closed = 0, scanned = 0;

for (const r of repos) {
  if (r.archived || !r.has_issues) continue;
  const owner = r.owner.login;
  const repo = r.name;
  // Treat every OpenSID tracking issue as Skip Stale, including future issues.
  if (`${owner}/${repo}`.toLowerCase() === __runtimeData.text("extension.javascript.JS_fd4ecfdd1de0af1aecab8e82")) {
    core.info(`SKIP ${owner}/${repo} — repository is exempt from stale checks`);
    continue;
  }

  const issues = await github.paginate(github.rest.issues.listForRepo, {
    owner, repo, state: 'open', per_page: 100,
  });

  for (const issue of issues) {
    if (issue.pull_request) continue; // lewati PR
    if (!issue.assignees || issue.assignees.length === 0) continue; // lewati issue tanpa assignee
    const labels = issue.labels.map(l => (typeof l === 'string' ? l : l.name));
    if (hasSkipLabel(labels)) continue; // lewati issue ber-label "Skip Stale" (case-insensitive)
    const cacheKey = `${stateRepository(r)}:${issue.number}`;
    if (state[cacheKey]?.updated === issue.updated_at && state[cacheKey].due > now) continue;
    scanned++;
    const number = issue.number;
    const hasUpdate = labels.includes(LABEL_UPDATE);
    const hasManager = labels.includes(LABEL_MANAGER);

    const [comments, events] = await Promise.all([
      github.paginate(github.rest.issues.listComments, {
        owner, repo, issue_number: number, per_page: 100,
      }),
      github.paginate(github.rest.issues.listEvents, {
        owner, repo, issue_number: number, per_page: 100,
      }),
    ]);
    const ours = (c) => c.body && (
      c.body.includes(MARK_UPDATE)
      || c.body.includes(MARK_MANAGER)
      || c.body.includes(MARK_CLOSED)
    );
    const botFlagComments = comments.filter(c => c.body && c.body.includes(MARK_UPDATE));
    const humanComments = comments.filter(c => !ours(c));
    const reopenedEvents = events.filter(e => e.event === 'reopened');

    const activityTimes = [
      new Date(issue.created_at).getTime(),
      ...humanComments.map(c => new Date(c.created_at).getTime()),
      ...reopenedEvents.map(e => new Date(e.created_at).getTime()),
    ];
    const lastActivityAt = Math.max(...activityTimes);
    const flagAt = botFlagComments.at(-1)?.created_at;
    state[cacheKey] = { updated: issue.updated_at, due: hasUpdate && flagAt
      ? Date.parse(flagAt) + CLOSE_DAYS * __runtimeData.value("extension.javascript.JS_619d6a33617fad349ba0aa57") : lastActivityAt + STALE_DAYS * __runtimeData.value("extension.javascript.JS_619d6a33617fad349ba0aa57") };

    const mention = (issue.assignees && issue.assignees.length)
      ? issue.assignees.map(a => '@' + a.login).join(' ')
      : 'tim terkait';
    if (hasUpdate) {
      const lastFlagAt = botFlagComments.length
        ? new Date(botFlagComments[botFlagComments.length - 1].created_at).getTime()
        : null;
      const respondedAfterFlag = lastFlagAt
        ? humanComments.some(c => new Date(c.created_at).getTime() > lastFlagAt)
          || reopenedEvents.some(e => new Date(e.created_at).getTime() > lastFlagAt)
        : humanComments.length > 0 || reopenedEvents.length > 0;

      if (respondedAfterFlag) {
        // Ada update baru/reopened selain komentar otomatis → bersihkan label.
        core.info(`CLEAR ${repo}#${number} — ada update baru, hapus label`);
        cleared++;
        if (!dryRun) {
          await github.rest.issues.removeLabel({ owner, repo, issue_number: number, name: LABEL_UPDATE });
          if (hasManager) {
            await github.rest.issues.removeLabel({ owner, repo, issue_number: number, name: LABEL_MANAGER });
          }
        }
      } else if (lastFlagAt && days(now - lastFlagAt) >= CLOSE_DAYS) {
        // Sudah 3 hari diberi "Perlu Pembaruan" tanpa update → tutup Not Planned.
        core.info(`CLOSE ${repo}#${number} — tutup sebagai Not Planned`);
        closed++;
        if (!dryRun) {
          const fresh = (await github.rest.issues.get({ owner, repo, issue_number: number })).data;
          if (fresh.state !== 'open' || fresh.updated_at !== issue.updated_at
              || hasSkipLabel(fresh.labels)) continue;
          await github.rest.issues.createComment({
            owner, repo, issue_number: number,
            body: `${MARK_CLOSED}\n` +
              `Issue ini ditutup otomatis dengan status **Not Planned** karena belum ada ` +
              `pembaruan selama ${CLOSE_DAYS} hari.\n\n` +
              `Buka kembali issue ini jika masih perlu untuk dikerjakan.\n\n` +
              `_Komentar ini dibuat otomatis._`,
          });
          await github.rest.issues.update({
            owner, repo, issue_number: number,
            state: 'closed', state_reason: 'not_planned',
          });
        }
      }
    } else {
      // Belum ada label "Perlu Pembaruan": cek staleness.
      if (days(now - lastActivityAt) >= STALE_DAYS) {
        core.info(`FLAG ${repo}#${number} — stale > ${STALE_DAYS} hari`);
        flagged++;
        if (!dryRun) {
          await ensureLabel(owner, repo, LABEL_UPDATE, 'FBCA04', 'Issue stale > 1 minggu, perlu pembaruan');
          await github.rest.issues.createComment({
            owner, repo, issue_number: number,
            body: `${MARK_UPDATE}\n` +
              `Halo ${mention},\n\n` +
              `Issue ini sudah tidak ada pembaruan selama lebih dari 1 minggu, ` +
              `sehingga diberi label **${LABEL_UPDATE}**.\n\n` +
              `Mohon untuk:\n` +
              `- Segera kerjakan dan **selesaikan issue ini hari ini**, atau\n` +
              `- Berikan update/progress di komentar issue ini yang menjelaskan ` +
              `kenapa issue ini belum bisa diselesaikan hari ini.\n\n` +
              `Jika dalam ${CLOSE_DAYS} hari belum ada pembaruan, issue ini akan ` +
              `ditutup dengan status Not Planned.\n\n` +
              `_Komentar ini dibuat otomatis._`,
          });
          await github.rest.issues.addLabels({ owner, repo, issue_number: number, labels: [LABEL_UPDATE] });
        }
      }
    }
  }
}

core.notice(`Selesai. Discan: ${scanned} issue · diberi label: ${flagged} · dibersihkan: ${cleared} · ditutup: ${closed}${dryRun ? ' (DRY RUN)' : ''}`);

};

