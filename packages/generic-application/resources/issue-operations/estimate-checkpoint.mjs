import { spawnSync } from 'node:child_process';

export function appendCheckpoint(output, github, save, record) {
  output.requests = github.count;
  output.journal.push({ ...record });
  try { save(); } catch (error) { github.blocked = true; throw error; }
}

/** Every intent must be durably acknowledged before the remote write is sent. */
export function estimateCheckpoint(input, spawn = spawnSync) {
  if (input.stage !== 'estimate' || input.dry_run) return () => {};
  const config = input.checkpoint;
  if (!config || !/^[a-f0-9]{32}$/.test(config.run) || !config.php || !config.artisan) {
    throw Error('Durable estimator checkpoint configuration required');
  }
  let sequence = 0;
  return output => {
    const result = spawn(config.php, [config.artisan, 'issues:checkpoint-estimate', `--run=${config.run}`, `--sequence=${++sequence}`], {
      input: JSON.stringify(output), encoding: 'utf8', timeout: 30000, maxBuffer: 4096,
    });
    let receipt;
    try { receipt = JSON.parse(result.stdout); } catch {}
    if (result.status !== 0 || receipt?.run !== config.run || receipt?.sequence !== sequence || receipt?.durable !== true) {
      throw Error('Durable estimator checkpoint was not acknowledged; stop without replay');
    }
  };
}
