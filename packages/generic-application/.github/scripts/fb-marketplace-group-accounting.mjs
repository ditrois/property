export const REQUIRED_GROUP_COUNT = 20;
export const REQUIRED_DESTINATION_COUNT = 21;
export const LEGACY_GROUP_NOTE = 'Legacy count was not backed by destination evidence and may include Marketplace; verify 1 Marketplace + 20 distinct groups.';

export function migrateLegacyGroupShareRecord(record) {
  if (record.group_share_verified_at
      || Number(record.destination_count) === REQUIRED_DESTINATION_COUNT) return false;

  const reportedCount = Number(record.group_share_count ?? record.shared_group_count);
  const legacyStatus = String(record.group_share_status ?? '');
  const hasLegacyClaim = Number.isFinite(reportedCount)
    || legacyStatus.startsWith('submitted');
  if (!hasLegacyClaim) return false;

  if (Number.isFinite(reportedCount)) record.group_share_reported_count = reportedCount;
  delete record.group_share_count;
  delete record.shared_group_count;
  record.group_share_status = 'unverified';
  record.group_share_verification_note = LEGACY_GROUP_NOTE;
  return true;
}

export function assertVerifiedGroupShareEvidence(evidence) {
  const marketplaceCount = Number(evidence?.marketplace_destination_count);
  const destinations = Array.isArray(evidence?.group_destinations)
    ? evidence.group_destinations.map((value) => String(value).trim()).filter(Boolean)
    : [];
  const uniqueGroups = new Set(destinations);

  if (marketplaceCount !== 1) throw new Error('Marketplace must be recorded as exactly one separate destination.');
  if (destinations.length !== REQUIRED_GROUP_COUNT || uniqueGroups.size !== REQUIRED_GROUP_COUNT) {
    throw new Error('Exactly 20 distinct Facebook group destinations are required.');
  }
  return true;
}

export function recordVerifiedGroupShare(record, evidence, verifiedAt = new Date().toISOString()) {
  assertVerifiedGroupShareEvidence(evidence);
  record.marketplace_destination_count = 1;
  record.group_share_count = REQUIRED_GROUP_COUNT;
  record.destination_count = REQUIRED_DESTINATION_COUNT;
  record.group_destinations = [...evidence.group_destinations];
  record.group_share_status = 'verified';
  record.group_share_verified_at = verifiedAt;
  delete record.group_share_reported_count;
  delete record.group_share_verification_note;
  return record;
}
