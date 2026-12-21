#!/bin/sh
# Installs OpenCart on the first start, and trusts the mock CMI's local certificate authority.
set -e

CA=/cmi-ca/caddy/pki/authorities/local/root.crt
for i in $(seq 1 30); do [ -f "$CA" ] && break; sleep 1; done
if [ -f "$CA" ]; then
  cp "$CA" /usr/local/share/ca-certificates/cmi-mock.crt
  update-ca-certificates > /dev/null 2>&1 || true
fi

if [ ! -f /var/www/html/config.php ] || [ ! -s /var/www/html/config.php ]; then
  echo "Installing OpenCart ${OC_VERSION} on port ${PORT}..."
  cp -a /opt/oc/upload/. /var/www/html/
  cp /var/www/html/config-dist.php /var/www/html/config.php
  cp /var/www/html/admin/config-dist.php /var/www/html/admin/config.php
  for i in $(seq 1 60); do mysqladmin ping -h db -uroot -proot --skip-ssl --silent 2>/dev/null || mysqladmin ping -h db -uroot -proot --silent 2>/dev/null && break; sleep 2; done
  mysql -h db -uroot -proot $( mysql --help 2>/dev/null | grep -q -- "--skip-ssl" && echo --skip-ssl ) -e "DROP DATABASE IF EXISTS ${DB_NAME}; CREATE DATABASE ${DB_NAME} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"
  cd /var/www/html/install
  php cli_install.php install --db_hostname db --db_username root --db_password root --db_database "${DB_NAME}" \
    --db_driver mysqli --db_port 3306 --db_prefix oc_ --username admin --password "${ADMIN_PASSWORD}" \
    --email admin@example.test --http_server "http://localhost:${PORT}/"
  cd /var/www/html
  rm -rf install
  # OpenCart 3 keeps its storage folder under system/ by default; fine for a test bench.
  chown -R www-data:www-data /var/www/html
fi

exec docker-php-entrypoint "$@"
