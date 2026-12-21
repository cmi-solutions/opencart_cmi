#!/bin/sh
# Deploys the extension and runs the scenarios on one shop (default oc305) or all.
# Usage: ./run.sh [oc303|oc305|all] [scenario ...]
set -e
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")"
SHOPS=${1:-oc305}
[ "$SHOPS" = "all" ] && SHOPS="oc303 oc305"
[ $# -gt 0 ] && shift
STATUS=0
for SHOP in $SHOPS; do
  for i in $(seq 1 90); do docker compose exec -T "$SHOP" test -f /var/www/html/system/storage/vendor/autoload.php -a ! -d /var/www/html/install && break; sleep 2; done
  ./deploy.sh "$SHOP" ${CMI_PACKAGE:-}
  # The mock of CMI is cmi.test: allowed as a CMI address (CMI_EXTRA_HOSTS, see the README).
  docker compose exec -T "$SHOP" sh -c 'for f in /var/www/html/config.php /var/www/html/admin/config.php; do [ -f $f ] && ! grep -q CMI_EXTRA_HOSTS $f && printf "%s\n" "define(\"CMI_EXTRA_HOSTS\", \"cmi.test\");" >> $f; done; true'
  # E-mails go to a file the scenarios read (PHP's mail()).
  docker compose exec -T "$SHOP" sh -c 'f=/usr/local/etc/php/conf.d/zz-cmi-mail.ini; [ -f $f ] || { echo "sendmail_path = \"cat >> /tmp/cmi-mail.log\"" > $f; apache2ctl -k graceful; sleep 2; }'
  # Each run reads its own PHP errors.
  docker compose exec -T "$SHOP" sh -c ': > /var/www/html/system/storage/logs/error.log' 2>/dev/null || true
  docker compose exec -T -u www-data "$SHOP" php /cmi-tests/harness.php "$@" || STATUS=1
done
exit $STATUS
