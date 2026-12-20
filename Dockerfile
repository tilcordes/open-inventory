FROM php:8.4-apache

# PHP extensions: GD for logo processing, pdo_mysql for MySQL/MariaDB.
# pdo_sqlite, mbstring, openssl and zlib are part of the base image.
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev; \
    docker-php-ext-configure gd --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" gd pdo_mysql; \
    rm -rf /var/lib/apt/lists/*

RUN set -eux; \
    a2enmod rewrite headers; \
    mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-open-inventory.ini
COPY docker/entrypoint.sh /usr/local/bin/open-inventory-entrypoint

WORKDIR /var/www/open-inventory
COPY . .

RUN set -eux; \
    chmod 0755 /usr/local/bin/open-inventory-entrypoint; \
    mkdir -p storage/database storage/sessions storage/uploads storage/logs; \
    chown -R www-data:www-data storage; \
    chmod -R u=rwX,g=rwX,o= storage

VOLUME ["/var/www/open-inventory/storage"]
EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD curl -fsS -o /dev/null http://localhost/login || exit 1

ENTRYPOINT ["open-inventory-entrypoint"]
CMD ["apache2-foreground"]
