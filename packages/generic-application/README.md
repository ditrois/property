# Property application

Public MIT-licensed Laravel/Filament application code. Operator configuration,
account routing, operational templates, schedules, media, ledgers, credentials,
and production data are not included. Missing required configuration fails closed.
The legacy `PrivateRuntime` PHP namespace is generic application code; the name
does not grant access to any private data. Typed generated constant traits live
only in the separately assembled runtime, never in this repository.

## Reproducible synthetic install and checks

On Linux, install PHP 8.5, Node 24, Composer, ffmpeg and jq. From this directory:

```sh
php build/verify-source.php
composer install --no-plugins --no-scripts --no-interaction --prefer-dist
npm ci --ignore-scripts --no-audit --no-fund
assets=$(mktemp -d /tmp/property-public-assets.XXXXXX)
node build/build-assets.mjs "$assets"
bash build/ci-linux.sh "$assets"
```

The CI script creates a disposable non-Git assembly, generates only synthetic
configuration and constant data from the public schema, and runs tests inside a
network namespace with read-only source. It retains the staff role, editor,
media, scheduler and missing-configuration checks, and separately tests the
normal application bootstrap, all migrations and four public/login routes.
Synthetic fixtures activate no operational schedules or real posting jobs.
No private checkout, operator document, environment file, credential or account
is needed. Source verification happens before generated fixture data is added.

The synthetic harness is not the production bootstrap and must not be enabled
on a live site. Production releases additionally require the separate private
data/validation component, full suite, isolated restore, source identity and
single-writer release admission. Public CI alone does not authorize deployment.
See BUILD_SCOPE.json for exact file hashes and THIRD_PARTY_NOTICES.md for
dependency, font, and asset attribution. No production media is distributed.
