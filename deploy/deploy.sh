#!/usr/bin/env bash
#
# Activates an uploaded release on the server (called by GitHub Actions via SSH).
#
#   deploy/deploy.sh <release-name>
#
# Layout below DEPLOY_PATH (e.g. /var/www/vhosts/fanclubs-ticketing.de/staging.fanclubs-ticketing.de):
#   releases/<release-name>/   uploaded build (vendor and public/build included)
#   shared/.env                server configuration (never in Git)
#   shared/storage/            logs, sessions, cache, uploads
#   current -> releases/...    Plesk docroot: current/public
#
# Rollback: ln -sfn releases/<older> current.tmp && mv -Tf current.tmp current
set -euo pipefail

RELEASE_NAME="${1:?release name missing}"
DEPLOY_PATH="${DEPLOY_PATH:-$(cd "$(dirname "$0")/../../.." && pwd)}"
PHP="${PHP_BIN:-/opt/plesk/php/8.4/bin/php}"
KEEP_RELEASES="${KEEP_RELEASES:-3}"

RELEASE="$DEPLOY_PATH/releases/$RELEASE_NAME"
SHARED="$DEPLOY_PATH/shared"

[ -d "$RELEASE" ] || { echo "Release $RELEASE not found" >&2; exit 1; }
[ -f "$SHARED/.env" ] || { echo "$SHARED/.env missing" >&2; exit 1; }

echo "Activating $RELEASE_NAME in $DEPLOY_PATH"

# Shared state
rm -rf "$RELEASE/storage"
ln -s "$SHARED/storage" "$RELEASE/storage"
ln -sfn "$SHARED/.env" "$RELEASE/.env"
mkdir -p "$SHARED/storage/app/public" "$SHARED/storage/framework/cache/data" \
         "$SHARED/storage/framework/sessions" "$SHARED/storage/framework/views" "$SHARED/storage/logs"

cd "$RELEASE"
"$PHP" artisan migrate --force --no-interaction
"$PHP" artisan optimize

# Switch atomically, then let running workers pick up the new code.
ln -sfn "$RELEASE" "$DEPLOY_PATH/current.tmp"
mv -Tf "$DEPLOY_PATH/current.tmp" "$DEPLOY_PATH/current"
"$PHP" "$DEPLOY_PATH/current/artisan" queue:restart

# Keep the newest releases only.
cd "$DEPLOY_PATH/releases"
ls -1t | tail -n +$((KEEP_RELEASES + 1)) | while read -r old; do
    [ "$old" != "$RELEASE_NAME" ] && rm -rf -- "$old"
done

echo "Done: current -> $RELEASE_NAME"
