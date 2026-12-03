#!/usr/bin/env bash
# Nightly backup of the LIVERN database and private storage. Keeps 14 days.
set -euo pipefail
APP_DIR=/var/www/livern
DEST=/var/backups/livern
STAMP=$(date +%Y%m%d-%H%M)
mkdir -p "$DEST" && chmod 700 "$DEST"

env_value() { grep -E "^$1=" "$APP_DIR/.env" | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
DB_CONNECTION=$(env_value DB_CONNECTION)

if [ "$DB_CONNECTION" = "mysql" ]; then
  MYSQL_PWD="$(env_value DB_PASSWORD)" mysqldump --single-transaction --no-tablespaces \
    -h "$(env_value DB_HOST)" -u "$(env_value DB_USERNAME)" "$(env_value DB_DATABASE)" | gzip > "$DEST/db-$STAMP.sql.gz"
else
  sqlite3 "$APP_DIR/database/database.sqlite" ".backup '$DEST/db-$STAMP.sqlite'" && gzip "$DEST/db-$STAMP.sqlite"
fi

tar -czf "$DEST/storage-$STAMP.tar.gz" -C "$APP_DIR" storage/app
find "$DEST" -type f -mtime +14 -delete
echo "$(date -Is) backup ok: $STAMP"
