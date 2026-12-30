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

## Instruction-only priority revisions

When recurring instructions change a selection order, render every member template
and verify the ordered stages, strict threshold boundary, date-level tie-breaks,
and continuation across the per-issue quota. Preserve member bindings, cadence,
activation dates, previous-open suppression and occurrence markers. Read back
explicitly requested open issue edits without changing state, assignees or labels.
These are instructions for participants; do not claim that the recurring renderer
sorts the external application queue or performs the participation actions.
