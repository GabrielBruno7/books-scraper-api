#!/bin/sh
set -e

chmod -R a+rwX storage bootstrap/cache

if [ "$PREPARE_APP" = "true" ]; then
    rm -f /tmp/ready
    [ -f .env ] || cp .env.example .env
    grep -q '^APP_KEY=base64' .env || php artisan key:generate --force
    chown "$(stat -c %u:%g .)" .env
    php artisan migrate --force
    touch /tmp/ready
fi

if [ "$1" = "php-fpm" ]; then
    exec "$@"
fi

exec su-exec www-data "$@"
