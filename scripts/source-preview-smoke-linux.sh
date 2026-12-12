#!/bin/sh
set -eu

root=$(cd -- "$(dirname -- "$0")/.." && pwd -P)
cd "$root"
test "$(uname -s)" = Linux
if [ "${1:-}" != --inside ]; then
    test "$#" -eq 0 && test "$(id -u)" -ne 0
    # Only the standalone tree is accepted. Do not use the private application.
    for excluded in .env .env.testing .env.production config runtime ops database/migrations bootstrap/app.php; do
        test ! -e "$excluded" && test ! -L "$excluded"
    done
    exec sudo -n unshare --net --mount --propagation private -- \
        /bin/sh "$root/scripts/source-preview-smoke-linux.sh" --inside "$(id -u)" "$(id -g)"
fi

test "$#" -eq 3 && test "$(id -u)" -eq 0
case "$2:$3" in *[!0-9:]*|0:*) exit 2 ;; esac
test "$(ip -o link show | awk -F ': ' '{print $2}')" = lo
test -z "$(ip route show)$(ip -6 route show)"
ip link set lo up
# Preserve read-only file/subtree mounts in a locally sealed source view.
mount --rbind "$root" "$root"
mount -o remount,bind,ro "$root"

scratch=$(mktemp -d /tmp/property-catalogue-smoke.XXXXXX)
chmod 0755 "$scratch"
state="$scratch/state"
mkdir -p "$state/storage/framework/cache/data" "$state/storage/framework/sessions" \
    "$state/storage/framework/views" "$state/storage/logs" "$state/cache" "$state/bootstrap/cache"
chown -R "$2:$3" "$state"
chmod 0700 "$state"
php_binary=$(command -v php)
key=$("$php_binary" -r 'echo base64_encode(random_bytes(32));')
output=$(sudo -n -u "#$2" -g "#$3" -- env -i PATH=/usr/local/bin:/usr/bin:/bin HOME="$state" TMPDIR="$state" \
    APP_ENV=testing APP_DEBUG=false APP_URL=http://preview.example.test APP_KEY="base64:$key" \
    DB_CONNECTION=sqlite DB_DATABASE=:memory: PROPERTY_SOURCE_PREVIEW_STATE="$state" \
    APP_CONFIG_CACHE="$state/cache/config.php" APP_SERVICES_CACHE="$state/cache/services.php" \
    APP_PACKAGES_CACHE="$state/cache/packages.php" APP_ROUTES_CACHE="$state/cache/routes.php" \
    APP_EVENTS_CACHE="$state/cache/events.php" VIEW_COMPILED_PATH="$state/storage/framework/views" \
    "$php_binary" -d memory_limit=512M tests/SourcePreview/catalogue-smoke.php)
printf '%s\n' "$output"
case "$output" in *'PASS: isolated Laravel boot,'*) ;; *) exit 1 ;; esac
