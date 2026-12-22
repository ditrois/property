// Local operator checkpoint files only. No browser, network or platform API calls.
import { createHash } from 'node:crypto';
import { readFile, writeFile, rename, open, unlink } from 'node:fs/promises';

const phases = ['prepared', 'submission_started', 'verified', 'held'];
export function executionKey(identity) {
  for (const field of ['platform', 'account', 'item_id', 'task_id', 'occurrence', 'action', 'payload_hash']) {
    if (typeof identity[field] !== 'string' || !identity[field].trim()) throw Error(`Missing execution identity: ${field}`);
  }
  if (!/^[a-f0-9]{64}$/.test(identity.payload_hash) || !Number.isFinite(Date.parse(identity.occurrence))) throw Error('Invalid payload hash/occurrence');
  return createHash('sha256').update(JSON.stringify(Object.fromEntries(['platform', 'account', 'item_id', 'task_id', 'occurrence', 'action', 'payload_hash'].map(k => [k, identity[k]])))).digest('hex');
}

export function recoveryStep(entry) {
  if (!entry) return 'fresh_live_preflight';
  if (entry.phase === 'verified') return 'done_for_this_action_key_only';
  if (entry.phase === 'submission_started') return 'verify_exact_existing_result_before_any_retry';
  if (entry.phase === 'held') return 'preserve_and_review_dependency';
  return 'repeat_live_preflight_not_submission';
}

export function checkpoint(journal, identity, phase, evidence = {}, at = new Date().toISOString()) {
  if (!journal || Array.isArray(journal) || typeof journal !== 'object' || journal.version !== 1) throw Error('Unknown journal schema; preserve and inspect it');
  if (!phases.includes(phase) || !Number.isFinite(Date.parse(at))) throw Error('Invalid checkpoint');
  if (Object.keys(evidence).some(k => ['phase', 'history', 'recorded_at', 'platform', 'account', 'item_id', 'task_id', 'occurrence', 'action', 'payload_hash'].includes(k))) throw Error('Evidence cannot overwrite checkpoint identity/state');
  if (journal.entries !== undefined && (!journal.entries || Array.isArray(journal.entries) || typeof journal.entries !== 'object')) throw Error('Invalid existing journal; preserve and inspect it');
  const key = executionKey(identity), old = journal.entries?.[key];
  if (old?.phase === phase) return journal; // no refresh of timestamps or new mutation
  const transitions = { prepared: ['submission_started', 'held'], submission_started: ['verified', 'held'], held: [], verified: [] };
  if ((!old && phase !== 'prepared') || (old && !transitions[old.phase]?.includes(phase))) throw Error('Unsafe checkpoint transition; reconcile the existing attempt');
  if (phase === 'submission_started' && Object.entries(journal.entries ?? {}).some(([k, e]) => k !== key && e.account === identity.account && e.platform === identity.platform && e.phase === 'submission_started')) throw Error('Another submission is unresolved for this profile');
  if (phase === 'verified' && (typeof evidence.observed_url !== 'string' || !evidence.observed_url.startsWith('https://')
      || typeof evidence.actual_status !== 'string' || !evidence.actual_status.trim() || evidence.readback_verified !== true
      || evidence.observed_item_id !== identity.item_id)) {
    throw Error('An observed exact result, actual status and verified readback are required');
  }
  if (phase === 'verified' && identity.action === 'renew' && evidence.renewal_confirmed !== true) {
    throw Error('An explicit observed renewal confirmation is required; active status or a missing button is insufficient');
  }
  return { version: 1, entries: { ...(journal.entries ?? {}), [key]: { ...old, ...identity, ...evidence, phase, recorded_at: at,
    history: [...(old?.history ?? []), { phase, at }] } } };
}

export async function saveCheckpoint(file, identity, phase, evidence = {}) {
  // Exclusive writer; a busy/crashed lock is not permission to bypass another operator.
  const lockPath = `${file}.lock`, lock = await open(lockPath, 'wx', 0o600);
  const temporary = `${file}.pending-${process.pid}`;
  try {
    let journal;
    try { journal = JSON.parse(await readFile(file, 'utf8')); }
    catch (e) { if (e.code !== 'ENOENT') throw e; journal = { version: 1, entries: {} }; }
    const next = checkpoint(journal, identity, phase, evidence);
    if (next !== journal) {
      await writeFile(temporary, JSON.stringify(next, null, 2), { mode: 0o600 });
      await rename(temporary, file);
    }
    return next;
  } finally {
    await lock.close();
    await unlink(lockPath);
  }
}
