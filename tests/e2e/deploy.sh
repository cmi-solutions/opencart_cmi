#!/bin/sh
# Copies the working tree's upload/ folder (or a package zip) into a shop, as OpenCart's
# Extension Installer would. Usage: ./deploy.sh oc305 [package.zip]
set -e
SHOP=${1:-oc305}
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")"
if [ -n "$2" ]; then
  docker compose cp "$2" "$SHOP":/tmp/cmi-package.zip
  docker compose exec -T "$SHOP" sh -c 'rm -rf /tmp/cmi-pkg && mkdir /tmp/cmi-pkg && cd /tmp/cmi-pkg && unzip -q /tmp/cmi-package.zip && cp -r /tmp/cmi-pkg/upload/. /var/www/html/ && chown -R www-data:www-data /var/www/html'
else
  docker compose exec -T "$SHOP" sh -c 'cp -r /cmi-src/. /var/www/html/ && chown -R www-data:www-data /var/www/html'
fi
# OpenCart caches compiled templates.
docker compose exec -T "$SHOP" sh -c 'rm -rf /var/www/html/system/storage/cache/* /var/www/html/system/storage/modification/* 2>/dev/null; true'
echo "Deployed to $SHOP"
