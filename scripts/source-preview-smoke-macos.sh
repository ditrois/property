#!/usr/bin/env bash
set -euo pipefail

property_preview_repo=$(cd -- "$(dirname -- "$0")/.." && pwd -P)
cd "$property_preview_repo"
test "$(uname -s)" = Darwin
test -x /usr/bin/sandbox-exec
property_preview_temp=$(mktemp -d /private/tmp/property-source-preview.XXXXXX)
mkdir -p "$property_preview_temp/storage/framework/"{cache/data,sessions,views} "$property_preview_temp/storage/logs" "$property_preview_temp/cache" "$property_preview_temp/bootstrap/cache"

# In addition to the empty environment, make the old project's secrets,
# configuration, private integrations and checkout writes unavailable.
property_preview_policy="(version 1) (allow default) (deny network*) (deny file-write*) (allow file-write* (subpath \"$property_preview_temp\") (literal \"/dev/null\"))"
for property_preview_private in \
    .env .env.testing .env.example .env.production .env.backup \
    bootstrap/app.php bootstrap/providers.php \
    routes/console.php routes/api.php routes/web.php \
    app/Providers/AppServiceProvider.php app/Providers/Filament/DashboardPanelProvider.php; do
    property_preview_policy+=" (deny file-read-data (literal \"$property_preview_repo/$property_preview_private\"))"
done
for property_preview_private in config ops deploy docs app/Console/Commands \
    app/Services/RecurringIssues app/Services/IssueOperations resources/recurring-issues resources/issue-operations; do
    property_preview_policy+=" (deny file-read-data (subpath \"$property_preview_repo/$property_preview_private\"))"
done
while IFS= read -r property_preview_private; do
    property_preview_policy+=" (deny file-read-data (literal \"$property_preview_repo/$property_preview_private\"))"
done < <(git ls-files 'app/Services/FbMarketplace*')

property_preview_autoload=${PROPERTY_SOURCE_PREVIEW_AUTOLOAD:-$property_preview_repo/vendor/autoload.php}
test -f "$property_preview_autoload"
property_preview_vendor=$(cd -- "$(dirname -- "$property_preview_autoload")" && pwd -P)
if [[ "$property_preview_vendor" != "$property_preview_repo/vendor" ]]; then
    property_preview_policy+=" (deny file-read-data (subpath \"$property_preview_repo/vendor\"))"
fi

property_preview_output=$(
    env -i PATH="$PATH" HOME="$property_preview_temp" TMPDIR="$property_preview_temp" \
        APP_ENV=testing APP_NAME="Property Source Preview" APP_DEBUG=false APP_URL=http://preview.example.test \
        APP_KEY="base64:$(openssl rand -base64 32)" DB_CONNECTION=sqlite DB_DATABASE=:memory: \
        PROPERTY_SOURCE_PREVIEW_STATE="$property_preview_temp" PROPERTY_SOURCE_PREVIEW_TRACE="${PROPERTY_SOURCE_PREVIEW_TRACE:-0}" \
        PROPERTY_SOURCE_PREVIEW_AUTOLOAD="$property_preview_autoload" COMPOSER_VENDOR_DIR="$property_preview_vendor" \
        APP_CONFIG_CACHE="$property_preview_temp/cache/config.php" \
        APP_SERVICES_CACHE="$property_preview_temp/cache/services.php" \
        APP_PACKAGES_CACHE="$property_preview_temp/cache/packages.php" \
        APP_ROUTES_CACHE="$property_preview_temp/cache/routes.php" \
        APP_EVENTS_CACHE="$property_preview_temp/cache/events.php" \
        VIEW_COMPILED_PATH="$property_preview_temp/storage/framework/views" \
        /usr/bin/sandbox-exec -p "$property_preview_policy" \
        php -d memory_limit=512M tests/SourcePreview/catalogue-smoke.php
)
printf '%s\n' "$property_preview_output"
# Detect even an early, silently handled exception.
[[ "$property_preview_output" == *"PASS: isolated Laravel boot,"* ]]
