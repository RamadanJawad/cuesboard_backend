#!/bin/sh
set -eu

if [ "${APP_CONFIG_CACHE:-true}" = "true" ]; then
    mkdir -p \
        bootstrap/cache \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views
    php artisan package:discover --ansi
    php artisan config:cache
fi

exec "$@"
