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
#   shared/backups/            database dumps taken before each migration
#   current -> releases/...    Plesk docroot: current/public
#
# Rollback: ln -sfn releases/<older> current.tmp && mv -Tf current.tmp current
set -euo pipefail

RELEASE_NAME="${1:?release name missing}"
DEPLOY_PATH="${DEPLOY_PATH:-$(cd "$(dirname "$0")/../../.." && pwd)}"
PHP="${PHP_BIN:-/opt/plesk/php/8.4/bin/php}"
KEEP_RELEASES="${KEEP_RELEASES:-3}"
KEEP_DUMPS="${KEEP_DUMPS:-5}"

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

# Database dump before migrating (shared/backups, newest KEEP_DUMPS kept).
# Credentials go through a temporary option file, never the command line.
env_value() {
    grep -E "^$1=" "$SHARED/.env" | tail -n 1 | cut -d= -f2- | sed -E "s/^\"(.*)\"\$/\\1/; s/^'(.*)'\$/\\1/"
}
BACKUP_DIR="$SHARED/backups"
DUMP="$BACKUP_DIR/$(date +%Y%m%d-%H%M%S)-before-$RELEASE_NAME.sql.gz"
DB_CNF=$(mktemp)
trap 'rm -f "$DB_CNF"' EXIT
chmod 600 "$DB_CNF"
printf '[client]\nhost=%s\nport=%s\nuser=%s\npassword="%s"\n' \
    "$(env_value DB_HOST)" "$(env_value DB_PORT)" "$(env_value DB_USERNAME)" "$(env_value DB_PASSWORD)" > "$DB_CNF"
mkdir -p "$BACKUP_DIR" && chmod 700 "$BACKUP_DIR"
# mariadb-dump: MariaDB 11+ no longer ships the mysqldump name
DUMP_BIN=$(command -v mariadb-dump || command -v mysqldump)
"$DUMP_BIN" --defaults-extra-file="$DB_CNF" --single-transaction --quick --no-tablespaces \
    "$(env_value DB_DATABASE)" | gzip > "$DUMP"
chmod 600 "$DUMP"
rm -f "$DB_CNF"
echo "Database dump: $DUMP"
ls -1t "$BACKUP_DIR"/*.sql.gz | tail -n +$((KEEP_DUMPS + 1)) | xargs -r rm -f --

cd "$RELEASE"

# Pending migrations: maintenance mode from before the migration until the switch, so the old
# code never serves requests against the new schema. storage/ is shared, so "down" from the new
# release also applies to the running one. The page is pre-rendered (no assets, no database).
# If anything fails, the site stays down on purpose: the schema may be half migrated.
MAINTENANCE=0
PENDING=$("$PHP" artisan migrate:status --pending --no-ansi)
if grep -q 'Pending' <<< "$PENDING"; then
    MAINTENANCE=1
    trap 'rm -f "$DB_CNF"; if [ "$MAINTENANCE" = 1 ]; then echo "DEPLOY FAILED: site stays in maintenance mode. Check the schema (dump: $DUMP), then: $PHP $DEPLOY_PATH/current/artisan up" >&2; fi' EXIT
    "$PHP" artisan down --render="errors::503" --retry=15
    echo "Maintenance mode on (pending migrations)"
fi

"$PHP" artisan migrate --force --no-interaction
"$PHP" artisan optimize

# Switch atomically, then let running workers pick up the new code.
ln -sfn "$RELEASE" "$DEPLOY_PATH/current.tmp"
mv -Tf "$DEPLOY_PATH/current.tmp" "$DEPLOY_PATH/current"
if [ "$MAINTENANCE" = 1 ]; then
    "$PHP" "$DEPLOY_PATH/current/artisan" up
    MAINTENANCE=0
    echo "Maintenance mode off"
fi
"$PHP" "$DEPLOY_PATH/current/artisan" queue:restart

# Keep the newest releases only.
cd "$DEPLOY_PATH/releases"
ls -1t | tail -n +$((KEEP_RELEASES + 1)) | while read -r old; do
    [ "$old" != "$RELEASE_NAME" ] && rm -rf -- "$old"
done

echo "Done: current -> $RELEASE_NAME"
