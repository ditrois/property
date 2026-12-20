# Generic property application component

Shared source for a synthetic public module and a separately assembled private
application. This component alone is not a complete operating website or a
deployment artifact. Its README does not grant publication/deployment authority.

Operator policy, account routing, private adapters, ledgers, media, credentials
and operational schedules remain separate. Missing configuration fails closed.
`build/boot.php` and `build/fixture-private-hooks.php` are CLI-only synthetic test
harnesses, not operating service providers. They never register production
credentials or posting destinations. The operating bootstrap must not load them.

The common Composer/npm manifests use one reviewed lock set. Complete-application
development commands require the separate application bootstrap. Isolated builds
install dependencies with plugins and install scripts disabled; no worker,
scheduler, migration or integration is started by dependency installation.

Generic source retains the MIT license and dependency/font attributions provided
with this component. Private inputs do not inherit a publication permission.
Local candidate tests are not hosted CI, a production-backup check or a release
approval. See the build scope for the exact reviewed source inventory.
