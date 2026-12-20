#!/bin/sh
set -eu

# Make sure the storage directories exist and belong to the web server user,
# also when an empty volume or a host directory is mounted.
STORAGE="${OI_STORAGE_PATH:-/var/www/open-inventory/storage}"
for dir in database sessions uploads logs; do
    mkdir -p "$STORAGE/$dir"
done
chown -R www-data:www-data "$STORAGE"
chmod -R u=rwX,g=rwX,o= "$STORAGE"

# Apply pending database migrations before the web server starts.
su -s /bin/sh www-data -c "php /var/www/open-inventory/bin/console migrate" || echo "Database migration failed, see the message above." >&2

exec docker-php-entrypoint "$@"
