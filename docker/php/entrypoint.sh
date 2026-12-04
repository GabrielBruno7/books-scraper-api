#!/bin/sh
set -e

# The code is bind-mounted from the host, so make the writable folders
# usable by www-data whatever the host user's uid is.
chmod -R a+rwX storage bootstrap/cache

# Only the API container prepares the app; the worker waits for it to be
# healthy, so they never race on .env or on migrations.
if [ "$PREPARE_APP" = "true" ]; then
    rm -f /tmp/ready
    [ -f .env ] || cp .env.example .env
    grep -q '^APP_KEY=base64' .env || php artisan key:generate --force
    # Keep .env editable by whoever owns the project on the host.
    chown "$(stat -c %u:%g .)" .env
    php artisan migrate --force
    touch /tmp/ready
fi

if [ "$1" = "php-fpm" ]; then
    # php-fpm drops its workers to www-data on its own.
    exec "$@"
fi

exec su-exec www-data "$@"
