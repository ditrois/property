# Filament 4 spreadsheet compatibility

The real installed and audited library is **OpenSpout 5.16.2**. No advisory is
ignored, no audit level changes, and no vulnerable library is retained as a
fallback. PHP 8.4+ is required; production and hosted CI already use PHP 8.5.

Stable `filament/actions` 4.17.5 still declares OpenSpout `^4.23`. The root
requirement declares the patched 5.x range and a pinned Composer inline alias
(`^5.16.2 || 5.16.2 as 4.33.0`) for that conservative dependency constraint.
The alias is not a claim that the entire OpenSpout 4 API is supported: application
code uses the OpenSpout 5 API, including immutable row/style objects. The lockfile,
installed metadata and security audit retain the real 5.16.2 version. Future
updates must continue to pass the compatibility checks, not bypass the audit.

`Exporter.php` is the MIT-licensed Filament 4.17.5 exporter from upstream commit
`15c56f60a8249976bdec79e2749f2ab1b36caa85`. Only `makeXlsxRow` is adapted using
the implementation already present on upstream's 6.x branch: pass no style to
`Row::fromValues`, or use `fromValuesWithStyles` for per-cell formatting.
The root classmap selects this reviewed copy and excludes the original exporter
from optimized classmap generation. No dependency files are edited in place.

The synthetic spreadsheet check verifies the installed version, autoload target,
unformatted and styled rows/headers, empty rows, CSV/ODS/XLSX roundtrips,
multi-sheet workbooks, real Filament XLSX queue-job assembly and on-demand export
generation. It uses only temporary synthetic files, no app/database boot or
external requests. Existing application import/export tests run separately in
the isolated full release validation.

The check deliberately pins the reviewed Filament version: an upgrade requires
rebasing this copy and retesting rather than silently using stale vendor code.
Remove the alias and compatibility copy together once a stable upstream release
supports the patched OpenSpout API. See `LICENSE.txt` for upstream attribution.
