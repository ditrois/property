# Property generic code and synthetic application checks

The generic code in this public repository is MIT licensed. Dependency and
asset licenses remain separate; see `THIRD_PARTY_NOTICES.md` in the generic module.
This is **not** the complete operating Property website or a production release.
Private policies, account routing, operating ledgers, credentials, original media,
operator-specific backend implementations and the original private history are not included.

## Two independent checks

- The root catalogue preview remains a read-only synthetic application.
  Its existing hosted CI and offline list/detail checks remain intact.
- `packages/generic-application` contains reviewed generic UI and command source,
  resource forms, six registered generic staff pages, synthetic scheduler/Buffer
  adapters, local media and signed-preview checks. Its hosted CI installs locked
  public dependencies, builds assets, then blocks networking for execution.
- The canonical source also includes neutral hooks for operational pages and
  commands. Their private backends, actual selector values, record lookup values
  and operational schedule configuration are deliberately absent. Positive private
  operating flows are not registered or claimed as hosted public coverage.

The synthetic adapters do not implement private operating policy. Passing public
CI does **not** prove that the complete private application was built or that
live schedules and third-party delivery work. Combined-application local tests
and restore results are separate from hosted public CI.

## Runtime/configuration boundary

Profile selectors and property lookups are neutral typed policy keys, not real
operator defaults. `build/fixtures/runtime-policy.json` contains generated
synthetic values only. Missing private settings fail closed. Synthetic hooks
retain original container-binding identity and cannot silently select a backend.

## Shared implementation alignment

The reviewed local composition no longer replaces the 28 aligned shared paths
with operational copies. The common implementation and lock set are used by
both profiles; test transports are selected only by the CLI fixture bootstrap.
The operational Rumah123 issue runbook stays behind a typed contract in the
private component. Trusted ingest repository/branch/workflow and actual profile,
record, pool membership and schedule values are private configuration, not
public defaults. Private positive flows still require their private component.

## CI boundary

The private-build boundary workflow is unchanged. Its private job remains skipped
on public PRs, and the isolation assertion checks that result. Public jobs use
GitHub-hosted runners with read-only contents, no inherited secrets, OIDC,
deployment environment, self-hosted access or artifact uploads.
No deployment or production activation is authorized by these changes.

## Dependency retrieval versus execution

Install locked Composer/npm dependencies without plugins or package scripts.
The generic module's asset builder writes only to a supplied empty directory;
`build/ci-linux.sh` runs on Linux with networking isolated and source read-only.
State is synthetic in-memory SQLite, temporary local storage and fake transports.
No real issues, social posts or provider requests are sent by these checks.
