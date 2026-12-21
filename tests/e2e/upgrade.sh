#!/bin/sh
# Upgrade test from version 1.x: reinstalls the shop, installs 1.x (legacy/cmi-1.x.ocmod.zip),
# writes 1.x settings and orders, copies the 2.0 files over it, and checks the result.
# Usage: ./upgrade.sh [oc303|oc305] [1.0|1.2]     (replaces the shop's data)
set -e
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")"
SHOP=${1:-oc305}
LEGACY=${2:-1.2}

docker compose rm -sf "$SHOP" > /dev/null
docker compose up -d "$SHOP" > /dev/null
for i in $(seq 1 90); do
  docker compose logs "$SHOP" 2>/dev/null | grep -q "SUCCESS" && docker compose exec -T "$SHOP" test ! -d /var/www/html/install && break
  sleep 3
done
sleep 3
# The mock of CMI is cmi.test: allowed as a CMI address (CMI_EXTRA_HOSTS, see the README).
docker compose exec -T "$SHOP" sh -c 'for f in /var/www/html/config.php /var/www/html/admin/config.php; do [ -f $f ] && ! grep -q CMI_EXTRA_HOSTS $f && printf "%s\n" "define(\"CMI_EXTRA_HOSTS\", \"cmi.test\");" >> $f; done; true'
docker compose cp "legacy/cmi-$LEGACY.ocmod.zip" "$SHOP":/tmp/legacy.zip
docker compose exec -T "$SHOP" sh -c 'rm -rf /tmp/legacy && mkdir /tmp/legacy && cd /tmp/legacy && unzip -q /tmp/legacy.zip && cp -r /tmp/legacy/upload/. /var/www/html/ && chown -R www-data:www-data /var/www/html'
docker compose exec -T -u www-data "$SHOP" php /cmi-tests/upgrade-check.php before "$LEGACY"
./deploy.sh "$SHOP" ${CMI_PACKAGE:-}
docker compose exec -T -u www-data "$SHOP" php /cmi-tests/upgrade-check.php after "$LEGACY"
