# Property application

Public application code, pull requests and GitHub-hosted synthetic CI live in
[ditrois/property](https://github.com/ditrois/property) (repository ID `1494898489`).
Private issues, operating data, configuration, independent validation fixtures
and historical documents live in
[ditrois/property-private](https://github.com/ditrois/property-private)
(ID `1078603133`). The repositories link directly, without a submodule.

## Code and operating-data boundary

`packages/generic-application` is the reviewed generic Laravel application.
The root catalogue is a separate small synthetic preview. Public CI uses
synthetic data and no production credentials. Public CI alone is not proof of a
successful live deployment or delivery through a third-party provider.

The live build combines this public source with the approved private data-only
component. Actual account routing, schedules, contacts, policies, credentials and
operating records are not public defaults. The private active tree is not a
second application checkout or deployment source. Its pre-cleanup code and
history remain in its archive tag and historical branches.

## CI ownership and runners

Pull-request and push CI run only in this public repository, using standard
GitHub-hosted Ubuntu runners (`ubuntu-24.04`). The workflow boundary policy and
regression tests under `ops/ci` reject self-hosted CI jobs, unexpected workflow
roles and repository-secret references in public CI.

The private repository has no pull-request or push CI pipeline. Its health
monitor and staged auction ingest remain operational callers, not CI. Private
component integrity checks and complete application/restore validation remain
inside the existing trusted, isolated release controller on the CI server;
private data and production credentials are never moved into public CI jobs.

## Automatic release pipeline

A permanent controller on the CI server observes protected public `main`,
requires green hosted CI, assembles the approved inputs and runs the complete
application, browser, automation and controller tests. It independently restores
the package in isolated containers before the separate issuer may sign it.
Signing and SSH keys stay outside jobs. No Mac or manual approval is needed.

The receiving server validates source identity, checksums and fresh evidence,
enforces a single writer and takes a verified offsite backup before applying a
release. The old application CI/deployment path is disabled. A held attempt is
never automatically reset or replayed; a later release needs a new reviewed
public commit. Private operating-data updates likewise need an approved,
immutable component revision and a new public release commit, even when the
application code is unchanged. Merge and CI success alone do not prove the new
component is active: verify the composed package, isolated restore, receiver
receipt and the active runtime data after deployment. Never reset a delivery
reservation to re-send an old commit. [Failure diagnostics](ops/release/README.md) record bounded source
locations without logging messages, tokens or local variables.

## Stable task history and canonical issue routing

Issue-generator destinations belong to approved private operating data, not the
public CI fixture catalog. Use the current canonical issue tracker, never a
historical code-repository alias whose issue feature may now be disabled.
Changing the destination must preserve the stable task ID, scope/occurrence
markers, schedule, assignee, previous-open guard and fixed Project estimate.

An explicitly approved terminal `skipped/no-replay` archive preserves original
POST claims and before/after evidence. It is not proof of issue creation or work
completion, and it must never clear a claim to retry the old occurrence. Unknown
POST outcomes remain documented as unknown. New legitimate occurrences still
use the existing duplicate guard. Validate private data changes without enabling
private CI or publishing operating data; release them through the existing
isolated composition, restore and single-writer delivery pipeline.

## Separate operational callers

The private repository retains two small callers: the existing read-only health
monitor and manual/local auction ingestion. Their implementations are pinned to
immutable public commits under `ops/monitor` and `ops/ingest`. Credentials remain
private. They are not duplicate application CI or deployment pipelines.
The Cloudflare health clock is under `ops/monitor/cron-fallback`; it is not an
application, issue-task or social-posting scheduler.

Use `property-private` for historical issue/PR URLs formerly under the private
`property` name. Original issue numbers, comments and history are retained;
issues were not copied. Historical procedures must not be executed against the
new public slug as if it were the private tracker.

## Licenses

The generic application is MIT licensed. Dependency and asset licenses remain
separate; see [third-party notices](packages/generic-application/THIRD_PARTY_NOTICES.md).
Private operating data, original media and credentials are not relicensed or
published by this repository.
