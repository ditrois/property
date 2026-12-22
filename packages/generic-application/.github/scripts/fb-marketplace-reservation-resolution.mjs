export function resolveRenderableAssignments(assignments, propertiesById, account) {
  const renderable = [];
  const unresolvedHistorical = [];
  const unresolvedPending = [];

  for (const assignment of assignments) {
    const propertyId = Number(assignment.property_id);
    const property = propertiesById.get(propertyId);
    if (property) {
      renderable.push({ ...assignment, property });
      continue;
    }

    if (assignment.status === 'assigned') unresolvedPending.push(propertyId);
    else unresolvedHistorical.push({ propertyId, status: assignment.status ?? 'unknown' });
  }

  if (unresolvedPending.length > 0) {
    throw new Error(
      `Unable to resolve pending reservations for ${account}: property IDs ${unresolvedPending.join(', ')}.`,
    );
  }

  if (unresolvedHistorical.length > 0) {
    const details = unresolvedHistorical
      .map(({ propertyId, status }) => `#${propertyId} (${status})`)
      .join(', ');
    console.warn(
      `Skipped ${unresolvedHistorical.length} historical reservation(s) for ${account} because the source properties no longer exist: ${details}. Ledger history was preserved.`,
    );
  }

  return renderable;
}
