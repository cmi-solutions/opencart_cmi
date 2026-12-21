# An OpenCart shop for the test bench. Apache listens on the same port inside the container as
# on the host, so the shop's own address (config.php) works from inside too (admin -> storefront).
ARG PHP_VERSION=8.3
FROM php:${PHP_VERSION}-apache

ARG OC_VERSION=3.0.5.1
ARG PORT=8302
ENV OC_VERSION=${OC_VERSION} PORT=${PORT}

# Old Debian releases of the older PHP images are only on archive.debian.org.
RUN set -e; \
    PKGS="libpng-dev libjpeg62-turbo-dev libzip-dev zlib1g-dev unzip ca-certificates default-mysql-client curl"; \
    if ! (apt-get update && apt-get install -y --no-install-recommends $PKGS); then \
      for f in /etc/apt/sources.list /etc/apt/sources.list.d/*; do [ -f "$f" ] && sed -i -e 's#deb.debian.org#archive.debian.org#g' -e 's#security.debian.org#archive.debian.org#g' -e '/-updates/d' "$f"; done; \
      apt-get -o Acquire::Check-Valid-Until=false update && apt-get install -y --no-install-recommends $PKGS; \
    fi; \
    docker-php-ext-configure gd --with-jpeg > /dev/null 2>&1 || docker-php-ext-configure gd --with-jpeg-dir=/usr/include/ --with-png-dir=/usr/include/; \
    docker-php-ext-install mysqli gd zip; \
    php -r 'exit(function_exists("imagecreatefromjpeg") ? 0 : 1);'; \
    rm -rf /var/lib/apt/lists/*

RUN curl -fsSL -o /tmp/oc.zip "https://github.com/opencart/opencart/releases/download/${OC_VERSION}/opencart-${OC_VERSION}.zip" \
 && mkdir /opt/oc && cd /opt/oc && unzip -q /tmp/oc.zip && rm /tmp/oc.zip \
 && (test -d /opt/oc/upload || mv /opt/oc/*/upload /opt/oc/upload)

RUN sed -i "s/Listen 80\$/Listen ${PORT}/" /etc/apache2/ports.conf \
 && sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf \
 && a2enmod rewrite \
 && { echo 'display_errors=Off'; echo 'log_errors=On'; echo 'error_reporting=E_ALL'; echo 'date.timezone=Africa/Casablanca'; } > /usr/local/etc/php/conf.d/bench.ini

COPY entrypoint.sh /usr/local/bin/bench-entrypoint
RUN chmod +x /usr/local/bin/bench-entrypoint
EXPOSE ${PORT}
ENTRYPOINT ["bench-entrypoint"]
CMD ["apache2-foreground"]
