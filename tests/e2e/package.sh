#!/bin/sh
# Installs dist/cmi.ocmod.zip with OpenCart's Extension Installer, then runs the scenarios on it.
# Usage: ./package.sh [oc402|oc410|all]
set -e
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")"
SHOPS=${1:-oc410}
[ "$SHOPS" = "all" ] && SHOPS="oc402 oc410"
STATUS=0
for SHOP in $SHOPS; do
  # The mock of CMI is cmi.test: allowed as a CMI address (CMI_EXTRA_HOSTS, see the README).
  docker compose exec -T "$SHOP" sh -c 'for f in /var/www/html/config.php /var/www/html/admin/config.php; do [ -f $f ] && ! grep -q CMI_EXTRA_HOSTS $f && printf "%s\n" "define(\"CMI_EXTRA_HOSTS\", \"cmi.test\");" >> $f; done; true'
  # E-mails go to a file the scenarios read (PHP's mail()).
  docker compose exec -T "$SHOP" sh -c 'f=/usr/local/etc/php/conf.d/zz-cmi-mail.ini; [ -f $f ] || { echo "sendmail_path = \"cat >> /tmp/cmi-mail.log\"" > $f; apache2ctl -k graceful; sleep 2; }'
  docker compose cp ../../dist/cmi.ocmod.zip "$SHOP":/tmp/cmi.ocmod.zip
  docker compose exec -T "$SHOP" sh -c 'chown -R www-data:www-data /var/www/html/extension /var/www/html/system/storage; : > /var/www/html/system/storage/logs/error.log'
  docker compose exec -T -u www-data "$SHOP" php /cmi-tests/install-package.php /tmp/cmi.ocmod.zip || STATUS=1
  docker compose exec -T -u www-data "$SHOP" php /cmi-tests/harness.php || STATUS=1
done
exit $STATUS
