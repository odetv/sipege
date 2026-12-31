#!/bin/bash
set -e

cd /var/www/html

mkdir -p \
    storage/app/backups \
    storage/app/private \
    storage/app/public \
    storage/app/temp \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache

if [ ! -L public/storage ]; then
    php artisan storage:link --force || true
fi

php artisan config:clear || true

if [ "${APP_ENV}" = "production" ] && [ -n "${APP_KEY}" ]; then
    php artisan route:cache || true
    php artisan view:cache || true
fi

exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf
