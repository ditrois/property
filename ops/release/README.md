# Issuer failure diagnostics

`issuer_failure_diagnostics.py` reports only bounded exception types and source
locations. It never records exception messages, process arguments, local
variables, HTTP bodies, environment values, tokens, signatures or keys.

The reviewed integration in `integration.json` adds this summary to the existing
held-delivery record and service status. It does not change admission, source
checks, clocks, signing, transport, permissions, retry rules or terminal records.
Each replacement must match exactly once in the independently pinned library.
Install as a new immutable CI-host library version and update its operator-owned
file inventory; retain the previous version. Never install from an untrusted job.

A held release remains held. Do not reset its journal or replay it. A new release
must have a new reviewed public source commit and pass all build/restore gates.

Run `python3 -m unittest discover -s ops/release -p 'test_*.py'`.
