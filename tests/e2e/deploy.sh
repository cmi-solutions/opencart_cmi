#!/bin/sh
# Copies the working tree's upload/ folder (or a package zip) into a shop's extension/cmi/
# folder, as OpenCart 4's Extension Installer would. Usage: ./deploy.sh oc410 [cmi.ocmod.zip]
set -e
SHOP=${1:-oc410}
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")"
if [ -n "$2" ]; then
  docker compose cp "$2" "$SHOP":/tmp/cmi-package.zip
  docker compose exec -T "$SHOP" sh -c 'rm -rf /var/www/html/extension/cmi && mkdir -p /var/www/html/extension/cmi && cd /var/www/html/extension/cmi && unzip -q /tmp/cmi-package.zip && chown -R www-data:www-data /var/www/html/extension/cmi'
else
  docker compose exec -T "$SHOP" sh -c 'rm -rf /var/www/html/extension/cmi && mkdir -p /var/www/html/extension/cmi && cp -r /cmi-src/. /var/www/html/extension/cmi/ && chown -R www-data:www-data /var/www/html/extension/cmi'
fi
# OpenCart caches compiled templates.
docker compose exec -T "$SHOP" sh -c 'rm -rf /var/www/html/system/storage/cache/* 2>/dev/null; true'
echo "Deployed to $SHOP"
