import { readFileSync, writeFileSync, renameSync } from 'node:fs';
import { estimateCheckpoint, appendCheckpoint } from './estimate-checkpoint.mjs';
import { GitHub, unresolvedWrites } from './github.mjs';
import { preflight, runStage, STAGES } from './operations.mjs';

const [inputPath, outputPath] = process.argv.slice(2);
const input = JSON.parse(readFileSync(inputPath, 'utf8'));
const output = { state: input.state, journal: input.resume ?? [], status: 'processing', requests: 0, failures: 0 };
for (const key of ['seen', 'cursors']) if (Array.isArray(output.state[key])) output.state[key] = {};
const durable = estimateCheckpoint(input);
const save = () => {
  writeFileSync(outputPath + '.tmp', JSON.stringify(output), { mode: 0o600 });
  renameSync(outputPath + '.tmp', outputPath);
  durable(output);
};
save();
let github;
try {
  if (!STAGES.includes(input.stage)) throw Error('Unsupported issue stage');
  process.env.DRY_RUN = String(input.dry_run);
  github = new GitHub({ token: process.env.ISSUE_OPERATIONS_TOKEN, dryRun: input.dry_run,
    propertyTrackerEnabled: input.property_tracker_identity_enabled === true,
    resume: input.resume ?? [],
    journal: record => appendCheckpoint(output, github, save, record),
  });
  const { repositories, gates } = await preflight(github);
  output.gates = gates;
  output.repository_count = repositories.length;
  if (input.stage === 'estimate') save();
  const core = { info() {}, notice() {}, warning(message) {
    output.failures++;
    output.error = String(message).replace(/(?:github_pat_|gh[pousr]_)[A-Za-z0-9_]+/g, '[redacted]').slice(0, 500);
  }, setFailed() { throw Error('Canonical stage rejected the input'); }, checkpoint(summary) { output.progress = summary; output.requests = github.count; save(); } };
  await runStage(input.stage, { github, state: output.state, repositories, activation: input.activation, now: input.now, dryRun: input.dry_run, core });
  output.status = github.blocked ? 'uncertain' : output.failures ? 'failed' : 'completed';
  output.requests = github.count;
} catch (error) {
  output.status = unresolvedWrites(output.journal).length ? 'uncertain' : 'failed';
  // Never emit raw API bodies or headers, which may contain private data.
  output.error = String(error.message).replace(/(?:github_pat_|gh[pousr]_)[A-Za-z0-9_]+/g, '[redacted]').slice(0, 500);
}
output.requests = github?.count ?? 0;
save();
if (output.status !== 'completed') process.exitCode = 1;
