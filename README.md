# Property catalogue preview

This is a read-only synthetic catalogue for reviewing the Property public
source boundary. It is not the production application, an open-source
license grant, or a drop-in replacement for the private repository.

- The catalogue uses a minimal read model plus synthetic in-memory SQLite.
  Staff accounts, operational model hooks, private integrations, migrations,
  media, credentials, schedulers, and dashboard routes are not included.
- Tests cover list and detail visibility, legacy IDs, hidden prices, the
  sitemap, HTTP write rejection, SQLite write rejection, and blocked network.
- Assets are neutral Blade templates with inline SVG/CSS. This code remains
  proprietary; dependencies retain their own licenses and notices.
- Install with `composer install --no-dev --no-interaction --no-scripts --no-plugins`.
  Then run `sh scripts/source-preview-smoke-linux.sh` in a disposable Linux
  environment or `bash scripts/source-preview-smoke-macos.sh` on macOS.
  Dependency retrieval is separate from application execution, which is offline.
- CI is GitHub-hosted and test-only. It has read-only permission, no secrets,
  no self-hosted runner, and no deployment or artifact upload.

This preview must not be represented as the full Property website.
