# Releasing recurring-task operating data

Task schedules, destinations, assignees, account references and issue bodies belong
to the approved private data component. Public synthetic fixtures are not live
configuration. A private component merge requires a new reviewed public release
commit and the existing trusted composition/restore pipeline before activation.

Before proposing a recurring-task revision:

1. Identify the exact immutable input component and intended task IDs. Preserve all
   unrelated definitions and paused tasks. New task families need an explicit
   activation boundary to avoid generating historical work.
2. Exercise the real renderer, schedule and runner with fake transports: correct
   destination and assignment, daily/weekend timing, prior-open suppression,
   independence of task scopes, same-occurrence reconciliation, and fail-closed
   discovery errors. Include new task families in the complete catalogue and
   calendar-boundary inventories as well as the focused tests. A human-edited title or assignee must not defeat the durable
   occurrence marker. A closed prior occurrence permits a later scheduled issue.
   For an additional member, verify the exact member-to-account binding and
   independent open-issue suppression in both directions. Preserve existing
   member definitions and activation dates, and reject pre-activation backlog.
3. Validate the complete member inventory and hashes, deterministic archive
   roundtrip, and zero application-code overrides. Keep all private inputs and
   fixtures outside public CI artifacts.
4. Obtain release authorization, pin the reviewed component, and pass public CI
   plus the complete isolated composed tests and restore checks. Preserve receiver
   admission, backup, single-writer and release-retention safeguards.
5. Verify the receiver receipt, running release and active catalogue/templates.
   Report readiness separately from issue delivery. Do not reset a held delivery,
   replay an uncertain POST, or create real test issues to prove configuration.

The web scheduler remains the only issue creator. Do not reintroduce retired
GitHub Actions creators or change monitoring as part of a task-data rollout.

## Retiring a recurring-task family

Disable every approved member of the exact family in private operating data,
rather than deleting definitions or changing the global scheduler. Verify the
complete family inventory, including members whose earlier issues are closed.
Only the intended enabled flags may change; retain task identities, templates,
calendar bindings, previous-open guards and all issue/execution history.

Before activation, check the semantic catalogue diff, unchanged archive members,
content inventory, archive digest and immutable component identity. Keep zero
application-code overrides. A private merge is not production proof: pin the
reviewed component through the approved controller and require a new public
release with the normal composed tests, restore and receiver admission gates.
Never reset held delivery records or generate real test issues for this check.

After rollout, verify the receiver receipt and running release, then read back
the entire family from the active catalogue: zero members may remain enabled.
Confirm that unrelated tasks and historical issues/executions remain unchanged.
If the approved operator binding is unavailable, leave activation pending;
neither a green public check nor a source archive proves the live switch is off.

## Instruction-only priority revisions

When recurring instructions change a selection order, render every member template
and verify the ordered stages, strict threshold boundary, date-level tie-breaks,
and continuation across the per-issue quota. Preserve member bindings, cadence,
activation dates, previous-open suppression and occurrence markers. Read back
explicitly requested open issue edits without changing state, assignees or labels.
These are instructions for participants; do not claim that the recurring renderer
sorts the external application queue or performs the participation actions.
