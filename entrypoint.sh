#!/bin/bash
# Boot script for the Madrasti Arabic Gibbon demo.
# "build" prepares and seeds the database inside the image; the default mode serves it.
set -e

MODE="${1:-serve}"
DATADIR=/var/lib/mysql
SOCK=/var/run/mysqld/mysqld.sock
DOCROOT=/var/www/html

start_db() {
  mkdir -p "$DATADIR" /var/run/mysqld
  chown -R mysql:mysql "$DATADIR" /var/run/mysqld
  if [ ! -d "$DATADIR/mysql" ]; then
    echo "[db] initialising datadir"
    mysql_install_db --user=mysql --datadir="$DATADIR" >/dev/null 2>&1 \
      || mariadb-install-db --user=mysql --datadir="$DATADIR" >/dev/null 2>&1
  fi
  echo "[db] starting mariadb"
  mysqld_safe --datadir="$DATADIR" --socket="$SOCK" \
    --innodb-buffer-pool-size=64M --performance-schema=0 \
    --max-connections=20 --bind-address=127.0.0.1 >/tmp/mysqld.log 2>&1 &
  for _ in $(seq 1 60); do
    if mysqladmin --socket="$SOCK" ping >/dev/null 2>&1; then return 0; fi
    sleep 1
  done
  echo "[db] mariadb failed to start"; cat /tmp/mysqld.log; exit 1
}

seed_db() {
  echo "[db] importing gibbon schema and demo data"
  mysql --socket="$SOCK" -uroot -e "CREATE DATABASE IF NOT EXISTS gibbon CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
  mysql --socket="$SOCK" -uroot --init-command="SET SESSION sql_mode='NO_ENGINE_SUBSTITUTION'" gibbon < "$DOCROOT/gibbon.sql"
  mysql --socket="$SOCK" -uroot --init-command="SET SESSION sql_mode='NO_ENGINE_SUBSTITUTION'" gibbon < "$DOCROOT/gibbon_demo.sql"
  echo "[db] arabicising demo data"
  php /opt/arabicize.php "$SOCK" root "" gibbon
}

write_config() {
  cat > "$DOCROOT/config.php" <<PHP
<?php
\$databaseServer = '127.0.0.1';
\$databasePort = 3306;
\$databaseUsername = '${DB_USER}';
\$databasePassword = '${DB_PASS}';
\$databaseName = 'gibbon';
\$guid = '${APP_GUID:-madrasti-gibbon-demo}';
\$caching = 1;
\$allowImpersonateUser = [];
PHP
  chown www-data:www-data "$DOCROOT/config.php"
}

start_db

DB_USER=gibbon
DB_PASS="${GIBBON_DB_PASSWORD:-school-demo-db}"
for HOST in localhost 127.0.0.1; do
  mysql --socket="$SOCK" -uroot -e "CREATE USER IF NOT EXISTS '${DB_USER}'@'${HOST}' IDENTIFIED BY '${DB_PASS}'; GRANT ALL PRIVILEGES ON gibbon.* TO '${DB_USER}'@'${HOST}'; FLUSH PRIVILEGES;" 2>/dev/null || true
done

if [ "$MODE" = "build" ]; then
  seed_db
  mysqladmin --socket="$SOCK" -uroot shutdown >/dev/null 2>&1 || true
  exit 0
fi

if ! mysql --socket="$SOCK" -uroot -e "USE gibbon" >/dev/null 2>&1; then
  seed_db
fi

BASE_URL="${RENDER_EXTERNAL_URL:-${APP_URL:-http://localhost}}"
mysql --socket="$SOCK" -uroot gibbon -e "UPDATE gibbonSetting SET value='${BASE_URL}' WHERE scope='System' AND name='absoluteURL';"

write_config
mkdir -p "$DOCROOT/uploads"
chown -R www-data:www-data "$DOCROOT/uploads" "$DOCROOT"

echo "[web] starting apache on ${BASE_URL}"
exec apache2-foreground
