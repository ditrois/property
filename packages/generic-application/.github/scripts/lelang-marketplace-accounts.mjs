/**
 * The Facebook account auction lots are posted from.
 *
 * Deliberately its own file rather than the four property Marketplace accounts: a
 * lelang lot is a state auction, not agency stock, and posting it from the
 * property pages would have them advertising listings they cannot sell.
 */

export const REQUIRED_ACCOUNT_KEYS = [
  'account', 'assignee', 'chromeProfile', 'facebookName', 'facebookUrl', 'whatsapp',
];

/** The marker left in the committed config for values only the operator knows. */
export const PLACEHOLDER = 'FILL_ME';

/**
 * Validate the configured accounts, throwing on anything unusable.
 *
 * Placeholders are rejected rather than tolerated: an unfilled `whatsapp` would
 * be pasted into public captions as the literal text FILL_ME, sending every
 * interested buyer nowhere. Failing the workflow is the cheaper outcome.
 */
export function assertUsableAccounts(accounts, source = 'account configuration') {
  if (!Array.isArray(accounts) || accounts.length === 0) {
    throw new Error(`No lelang Marketplace account configured in ${source}.`);
  }

  for (const account of accounts) {
    const name = account?.account ?? '(unknown)';

    for (const key of REQUIRED_ACCOUNT_KEYS) {
      const value = String(account?.[key] ?? '').trim();

      if (!value) {
        throw new Error(`Missing ${key} for lelang Marketplace account ${name}.`);
      }

      if (value === PLACEHOLDER) {
        throw new Error(
          `${source} still has the placeholder ${key} for ${name}. Fill in the real `
          + 'Chrome profile, Facebook URL and WhatsApp number before running.',
        );
      }
    }
  }

  return accounts;
}

/** "Info Lelang" for the single dedicated account; "Semua akun" if more are added. */
export function accountLabel(accounts) {
  return accounts.length === 1 ? accounts[0].account : 'Semua akun';
}
